<?php

namespace App\Services;

use App\Models\Advertisement;
use App\Models\Client;
use App\Models\ManifestRevision;
use App\Models\MediaAsset;
use App\Models\TvDevice;
use Carbon\CarbonImmutable;

final class ManifestService
{
    public function __construct(private MediaService $media) {}

    public function bump(?int $clientId): void
    {
        foreach (['horizontal', 'vertical'] as $orientation) {
            $scopeKey = $clientId ? 'client:'.$clientId.':'.$orientation : 'matrix:'.$orientation;
            $revision = ManifestRevision::firstOrCreate(
                ['scope_key' => $scopeKey],
                ['client_id' => $clientId, 'orientation' => $orientation, 'revision' => 0]
            );
            $revision->increment('revision');
        }
    }

    public function revision(Client $client, string $orientation): string
    {
        $matrix = ManifestRevision::where('scope_key', 'matrix:'.$orientation)->value('revision') ?? 0;
        $own = ManifestRevision::where('scope_key', 'client:'.$client->id.':'.$orientation)->value('revision') ?? 0;

        return 'm'.$matrix.'-c'.$own;
    }

    public function build(Client $client, string $orientation, ?int $unitId = null, ?int $pointId = null, ?int $tvDeviceId = null, bool $forPlayer = false): array
    {
        $now = CarbonImmutable::now();
        $subscription = $client->subscriptions()->latest('id')->first();
        $entitled = $subscription ? $subscription->isEntitled() : true;
        $operational = $client->active && in_array($client->status, ['prospect', 'active'], true) && $entitled;
        $ads = $operational ? $this->eligible($client->id, false, $orientation, $now) : collect();
        $fallback = false;

        $items = $this->items($ads, $unitId, $pointId, $tvDeviceId, $orientation);
        if ($items->isEmpty()) {
            $ads = $this->eligible(null, true, $orientation, $now);
            $fallback = $ads->isNotEmpty();
            $items = $this->items($ads, $unitId, $pointId, $tvDeviceId, $orientation);
        }

        $mode = $items->isNotEmpty() ? ($fallback ? 'institutional' : 'content') : 'neutral';

        return [
            'revision' => $this->revision($client, $orientation),
            'server_time' => $now->toISOString(),
            'orientation' => $orientation,
            'authorization_until' => $now->addMinutes(config('indoor.advertising.manifest_url_minutes', 10))->toISOString(),
            'items' => $items,
            'fallback' => $fallback,
            'fallback_reason' => $forPlayer ? null : ($fallback ? ($operational ? 'no_valid_client_content' : 'client_not_operational') : null),
            'operational' => $operational,
            'mode' => $mode,
        ];
    }

    public function assetAllowedForDevice(TvDevice $device, MediaAsset $asset): bool
    {
        $point = $device->point()->first();
        if (! $point) {
            return false;
        }
        $manifest = $this->build($device->client()->firstOrFail(), $device->orientation, $point->unit_id, $point->id, $device->id, true);

        return collect($manifest['items'])->contains(fn (array $item): bool => (int) $item['media_id'] === (int) $asset->id);
    }

    private function items($ads, ?int $unitId, ?int $pointId, ?int $tvDeviceId, string $orientation)
    {
        return $ads->map(function (Advertisement $ad) use ($unitId, $pointId, $tvDeviceId, $orientation): ?array {
            if (! $this->matchesTarget($ad, $unitId, $pointId, $tvDeviceId)) {
                return null;
            }
            $variant = $ad->variants->first(fn ($item) => $item->orientation === $orientation
                && $item->status === 'ready' && ($item->renderedMedia?->isReady() || $item->media?->isReady()));
            if (! $variant) {
                return null;
            }
            $asset = $variant->renderedMedia ?: $variant->media;

            return [
                'ad_id' => $ad->id,
                'variant_id' => $variant->id,
                'title' => $ad->title,
                'category' => $ad->category,
                'duration_seconds' => $ad->duration_seconds,
                'order' => $ad->sort_order,
                'starts_at' => $ad->starts_at?->toISOString(),
                'ends_at' => $ad->ends_at?->toISOString(),
                'media_id' => $asset->id,
                'media_type' => $asset->media_type,
                'mime_type' => $asset->mime_type,
                'checksum_sha256' => $asset->checksum_sha256,
                'bytes' => $asset->original_bytes,
                'url' => $this->media->downloadUrl($asset, $tvDeviceId),
            ];
        })->filter()->sortBy(fn (array $item) => sprintf('%010d-%010d', $item['order'], $item['ad_id']))->values();

        return $items;
    }

    private function eligible(?int $clientId, bool $fallback, string $orientation, CarbonImmutable $now)
    {
        return Advertisement::query()->with(['variants.media', 'variants.renderedMedia', 'targets'])
            ->where('client_id', $clientId)
            ->where('is_fallback', $fallback)
            ->where('status', 'active')
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', $now))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
            ->whereHas('variants', fn ($q) => $q->where('orientation', $orientation)->where('status', 'ready'))
            ->orderBy('sort_order')->orderBy('id')->get();
    }

    private function matchesTarget(Advertisement $ad, ?int $unitId, ?int $pointId, ?int $tvDeviceId): bool
    {
        if ($ad->targets->isEmpty()) {
            return true;
        }
        if ($unitId === null && $pointId === null && $tvDeviceId === null) {
            return true;
        }

        return $ad->targets->contains(function ($target) use ($unitId, $pointId, $tvDeviceId): bool {
            return ($target->tv_device_id !== null && $target->tv_device_id === $tvDeviceId)
                || ($target->point_id !== null && $target->point_id === $pointId)
                || ($target->unit_id !== null && $target->unit_id === $unitId);
        });
    }
}
