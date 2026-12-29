<?php

namespace App\Services;

use App\Models\BiPlaybackDaily;
use App\Models\TvPlayEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

final class BiAggregationService
{
    public function aggregate(?CarbonImmutable $day = null, ?User $actor = null): array
    {
        $target = ($day ?? CarbonImmutable::now())->startOfDay();
        $from = $target;
        $to = $target->endOfDay();
        $aggregatedAt = now();

        $rows = TvPlayEvent::query()
            ->whereBetween('occurred_at', [$from, $to])
            ->select('client_id', 'tv_device_id', 'advertisement_id', 'media_asset_id', 'event_type')
            ->selectRaw('COUNT(*) as event_count')
            ->selectRaw('COALESCE(SUM(duration_ms), 0) as duration_ms')
            ->groupBy('client_id', 'tv_device_id', 'advertisement_id', 'media_asset_id', 'event_type')
            ->get();

        $payload = [];
        foreach ($rows as $row) {
            $key = implode(':', [
                $target->format('Y-m-d'),
                $row->client_id,
                $row->tv_device_id ?? 'null',
                $row->advertisement_id ?? 'null',
                $row->media_asset_id ?? 'null',
            ]);
            $current = $payload[$key] ?? [
                'day' => $target->toDateString(),
                'client_id' => (int) $row->client_id,
                'tv_device_id' => $row->tv_device_id ? (int) $row->tv_device_id : null,
                'advertisement_id' => $row->advertisement_id ? (int) $row->advertisement_id : null,
                'media_asset_id' => $row->media_asset_id ? (int) $row->media_asset_id : null,
                'aggregation_key' => $key,
                'started_count' => 0,
                'completed_count' => 0,
                'failed_count' => 0,
                'duration_ms' => 0,
                'aggregated_at' => $aggregatedAt,
                'created_at' => $aggregatedAt,
                'updated_at' => $aggregatedAt,
            ];
            $eventCount = (int) $row->event_count;
            $eventType = (string) $row->event_type;
            if ($eventType === 'started') {
                $current['started_count'] += $eventCount;
            } elseif ($eventType === 'completed') {
                $current['completed_count'] += $eventCount;
            } elseif ($eventType === 'failed') {
                $current['failed_count'] += $eventCount;
            }
            $current['duration_ms'] += (int) $row->duration_ms;
            $current['aggregated_at'] = $aggregatedAt;
            $current['updated_at'] = $aggregatedAt;
            $payload[$key] = $current;
        }

        if ($payload !== []) {
            BiPlaybackDaily::query()->upsert(
                array_values($payload),
                ['aggregation_key'],
                ['started_count', 'completed_count', 'failed_count', 'duration_ms', 'aggregated_at', 'updated_at']
            );
        }

        $result = ['day' => $target->toDateString(), 'rows' => count($payload), 'events' => $rows->sum('event_count')];
        Audit::record('bi.aggregate', $actor, details: $result);

        return $result;
    }
}
