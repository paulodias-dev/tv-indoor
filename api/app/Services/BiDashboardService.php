<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Invoice;
use App\Models\MediaAsset;
use App\Models\MediaObject;
use App\Models\Point;
use App\Models\Subscription;
use App\Models\TvDevice;
use App\Models\TvPlayEvent;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class BiDashboardService
{
    public function __construct(private Access $access, private BiAlertService $alerts) {}

    public function summary(User $actor, array $filters): array
    {
        $range = $this->range($filters);
        $clientQuery = $this->clientQuery($actor, $filters['client_id'] ?? null);
        $clientIds = $clientQuery->pluck('clients.id')->map(fn ($id): int => (int) $id)->all();
        $clientModels = $clientIds === [] ? collect() : Client::whereIn('id', $clientIds)->get(['id', 'name', 'status', 'active', 'created_at']);
        $now = now();

        $this->alerts->sync($actor);

        $clientStats = [
            'active' => $clientModels->where('active', true)->where('status', 'active')->count(),
            'inactive' => $clientModels->where(fn (Client $client): bool => ! $client->active || in_array($client->status, ['inactive', 'archived'], true))->count(),
            'new' => $clientModels->whereBetween('created_at', [$range['from'], $range['to']])->count(),
            'overdue' => $this->overdueClientCount($clientIds, $now),
        ];

        $loginStats = $this->loginStats($clientIds, $now);
        $tvStats = $this->tvStats($actor, $clientIds, $filters);
        $financial = $this->financial($actor, $clientIds, $range, $now);
        $storage = $this->storage($actor, $clientIds);
        $playback = $this->playback($actor, $tvStats['device_ids'], $range);
        $charts = $this->charts($clientIds, $tvStats['device_ids'], $range, $actor);
        $alertSummary = $this->access->can($actor, 'alert.view')
            ? $this->alerts->summary($actor)
            : ['open' => null, 'acknowledged' => null, 'unread' => null, 'critical' => null];

        return [
            'period' => ['from' => $range['from']->toISOString(), 'to' => $range['to']->toISOString(), 'days' => $range['days']],
            'scope' => ['client_id' => $filters['client_id'] ?? null, 'unit_id' => $filters['unit_id'] ?? null, 'point_id' => $filters['point_id'] ?? null],
            'updated_at' => now()->toISOString(),
            'widgets' => [
                'clients' => ['visible' => true, ...$clientStats, 'drilldown' => 'clients'],
                'logins' => ['visible' => true, ...$loginStats, 'drilldown' => 'login_inactive'],
                'billing' => $financial,
                'tvs' => ['visible' => $tvStats['visible'], ...collect($tvStats)->except(['visible', 'device_ids'])->all(), 'drilldown' => 'tvs'],
                'storage' => $storage,
                'playback' => ['visible' => $playback['visible'], ...collect($playback)->except(['visible'])->all(), 'drilldown' => 'playback'],
                'alerts' => ['visible' => $this->access->can($actor, 'alert.view'), ...$alertSummary, 'drilldown' => 'alerts'],
            ],
            'charts' => $charts,
            'top_clients' => $this->topClients($clientModels, $tvStats['rows'], $playback['by_client']),
        ];
    }

    public function drilldown(User $actor, string $type, array $filters): array
    {
        $range = $this->range($filters);
        $clientQuery = $this->clientQuery($actor, $filters['client_id'] ?? null);
        $clientIds = $clientQuery->pluck('clients.id')->map(fn ($id): int => (int) $id)->all();

        return match ($type) {
            'clients' => $this->clientDrilldown($clientQuery, $range),
            'login_inactive' => $this->loginDrilldown($clientQuery),
            'invoices' => $this->invoiceDrilldown($actor, $clientIds, $range),
            'tvs' => $this->tvDrilldown($actor, $filters),
            'alerts' => $this->alertDrilldown($actor),
            'playback' => $this->playbackDrilldown($actor, $clientIds, $range),
            'storage' => $this->storageDrilldown($actor, $clientIds),
            default => abort(422, 'Detalhamento BI inválido.'),
        };
    }

    private function clientDrilldown(Builder $query, array $range): array
    {
        $page = $query->select('clients.*')->withCount(['users as client_users_count'])->orderBy('name')->paginate(30);
        $overdue = Invoice::whereIn('client_id', $page->getCollection()->pluck('id'))->whereIn('status', ['open', 'overdue'])->where('due_at', '<', now())->pluck('client_id')->flip();

        return $this->page($page, fn (Client $client): array => [
            'id' => $client->id, 'name' => $client->name, 'status' => $client->status, 'active' => $client->active,
            'created_at' => $client->created_at?->toISOString(), 'users_count' => $client->client_users_count,
            'overdue' => $overdue->has($client->id), 'period' => ['from' => $range['from']->toISOString(), 'to' => $range['to']->toISOString()],
        ]);
    }

    private function loginDrilldown(Builder $query): array
    {
        $clients = $query->select('clients.*')->orderBy('name')->get();
        $lastLogins = DB::table('users')->whereIn('client_id', $clients->pluck('id'))->whereNull('deleted_at')->select('client_id')->selectRaw('MAX(last_login_at) as last_login_at')->groupBy('client_id')->get()->keyBy('client_id');
        $cutoff = now()->subDays($this->settingNumber('inactive_login_days', 7));
        $data = $clients->map(function (Client $client) use ($lastLogins, $cutoff): array {
            $last = $lastLogins->get($client->id)?->last_login_at;

            return ['id' => $client->id, 'name' => $client->name, 'last_login_at' => $last, 'never_logged_in' => $last === null, 'inactive' => $last === null || CarbonImmutable::parse($last)->isBefore($cutoff)];
        })->filter(fn (array $item): bool => $item['inactive'])->values();

        return ['data' => $data, 'current_page' => 1, 'last_page' => 1, 'per_page' => $data->count(), 'total' => $data->count()];
    }

    private function invoiceDrilldown(User $actor, array $clientIds, array $range): array
    {
        $this->access->require($actor, 'invoices.view');
        $page = Invoice::query()->whereIn('client_id', $clientIds)->with('client:id,name')->whereBetween('due_at', [$range['from'], $range['to']])->latest('due_at')->paginate(30);

        return $this->page($page, fn (Invoice $invoice): array => [...$invoice->publicData(), 'client_name' => $invoice->client?->name]);
    }

    private function tvDrilldown(User $actor, array $filters): array
    {
        $this->access->require($actor, 'tv.monitor');

        return app(TvRuntimeService::class)->monitor($actor, array_filter([
            'page' => $filters['page'] ?? 1, 'client_id' => $filters['client_id'] ?? null,
            'connection_status' => $filters['connection_status'] ?? null, 'q' => $filters['q'] ?? null,
        ], fn ($value): bool => $value !== null && $value !== ''));
    }

    private function alertDrilldown(User $actor): array
    {
        $this->access->require($actor, 'alert.view');

        return $this->alerts->list($actor, ['status' => 'open']);
    }

    private function playbackDrilldown(User $actor, array $clientIds, array $range): array
    {
        $this->access->require($actor, 'playback.view');
        $page = TvPlayEvent::query()->whereIn('client_id', $clientIds)->with(['device:id,name', 'advertisement:id,title'])->whereBetween('occurred_at', [$range['from'], $range['to']])->latest('occurred_at')->paginate(50);

        return $this->page($page, fn (TvPlayEvent $event): array => [
            'id' => $event->id, 'event_id' => $event->event_id, 'event_type' => $event->event_type, 'occurred_at' => $event->occurred_at?->toISOString(),
            'tv_name' => $event->device?->name, 'advertisement' => $event->advertisement?->title, 'media_asset_id' => $event->media_asset_id,
        ]);
    }

    private function storageDrilldown(User $actor, array $clientIds): array
    {
        $this->access->require($actor, 'media.view');
        $page = MediaAsset::query()->whereIn('client_id', $clientIds)->with('client:id,name')->withSum(['objects as storage_bytes' => fn ($query) => $query->where('status', 'active')], 'bytes')->latest('id')->paginate(30);

        return $this->page($page, fn (MediaAsset $asset): array => [
            'id' => $asset->id, 'title' => $asset->title, 'client_name' => $asset->client?->name, 'media_type' => $asset->media_type,
            'status' => $asset->status, 'storage_bytes' => (int) ($asset->storage_bytes ?? 0), 'last_played_at' => $asset->last_played_at?->toISOString(),
        ]);
    }

    private function loginStats(array $clientIds, $now): array
    {
        if ($clientIds === []) {
            return ['inactive' => 0, 'never' => 0];
        }
        $rows = DB::table('users')->whereIn('client_id', $clientIds)->whereNull('deleted_at')->select('client_id')->selectRaw('MAX(last_login_at) as last_login_at')->groupBy('client_id')->get();
        $cutoff = $now->copy()->subDays($this->settingNumber('inactive_login_days', 7));
        $never = $rows->filter(fn ($row): bool => $row->last_login_at === null)->count();
        $inactive = $rows->filter(fn ($row): bool => $row->last_login_at === null || CarbonImmutable::parse($row->last_login_at)->isBefore($cutoff))->count();
        $withNoUser = max(0, count($clientIds) - $rows->count());

        return ['inactive' => $inactive + $withNoUser, 'never' => $never + $withNoUser];
    }

    private function tvStats(User $actor, array $clientIds, array $filters): array
    {
        if (! $this->access->can($actor, 'tv.monitor') || $clientIds === []) {
            return ['visible' => false, 'registered' => 0, 'contracted' => null, 'online' => 0, 'delayed' => 0, 'offline' => 0, 'never_connected' => 0, 'blocked' => 0, 'no_content' => 0, 'device_ids' => [], 'rows' => collect()];
        }
        $query = TvDevice::query()->whereIn('client_id', $clientIds)->with(['state', 'point', 'client:id,name,status,active']);
        if (! empty($filters['point_id'])) {
            $point = Point::whereKey($filters['point_id'])->whereIn('client_id', $clientIds)->firstOrFail();
            $query->where('point_id', $point->id);
        } elseif (! empty($filters['unit_id'])) {
            $query->whereHas('point', fn ($point) => $point->where('unit_id', $filters['unit_id'])->whereIn('client_id', $clientIds));
        }
        $rows = $query->get();
        $subscriptions = Subscription::whereIn('client_id', $clientIds)->latest('id')->get()->groupBy('client_id')->map(fn ($items) => $items->first());
        $stats = ['visible' => true, 'registered' => $rows->count(), 'contracted' => 0, 'online' => 0, 'delayed' => 0, 'offline' => 0, 'never_connected' => 0, 'blocked' => 0, 'no_content' => 0, 'device_ids' => $rows->pluck('id')->map(fn ($id): int => (int) $id)->all(), 'rows' => $rows];
        foreach ($rows as $device) {
            $connection = $this->connectionStatus($device->state?->last_seen_at);
            $stats[$connection]++;
            $subscription = $subscriptions->get($device->client_id);
            if ($device->status !== 'active' || ! $device->client?->isOperational() || ($subscription && ! $subscription->isEntitled())) {
                $stats['blocked']++;
            }
            if (($device->state?->content_mode ?? 'neutral') === 'neutral' && $connection !== 'offline') {
                $stats['no_content']++;
            }
        }
        $stats['contracted'] = $subscriptions->filter(fn (Subscription $subscription): bool => $subscription->isEntitled())->sum(fn (Subscription $subscription): int => (int) ($subscription->limits['tvs'] ?? 0));

        return $stats;
    }

    private function financial(User $actor, array $clientIds, array $range, $now): array
    {
        if (! $this->access->can($actor, 'invoices.view') || $clientIds === []) {
            return ['visible' => false, 'overdue_count' => null, 'overdue_amount_cents' => null, 'due_count' => null, 'due_amount_cents' => null, 'received_amount_cents' => null, 'drilldown' => null];
        }
        $base = Invoice::whereIn('client_id', $clientIds);
        $overdue = (clone $base)->whereIn('status', ['open', 'overdue'])->where('due_at', '<', $now);
        $due = (clone $base)->where('status', 'open')->whereBetween('due_at', [$now, $range['to']]);
        $received = DB::table('payments')->join('invoices', 'invoices.id', '=', 'payments.invoice_id')->whereIn('invoices.client_id', $clientIds)->whereNotNull('payments.confirmed_at')->whereBetween('payments.confirmed_at', [$range['from'], $range['to']]);

        return [
            'visible' => true, 'overdue_count' => $overdue->count(), 'overdue_amount_cents' => (int) $overdue->sum('amount_cents'),
            'due_count' => $due->count(), 'due_amount_cents' => (int) $due->sum('amount_cents'), 'received_amount_cents' => (int) $received->sum('payments.amount_cents'),
            'drilldown' => 'invoices',
        ];
    }

    private function storage(User $actor, array $clientIds): array
    {
        if (! $this->access->can($actor, 'media.view') || $clientIds === []) {
            return ['visible' => false, 'bytes' => null, 'objects' => null, 'failed' => null, 'processing' => null, 'measured_at' => null, 'drilldown' => null];
        }
        $assetIds = MediaAsset::whereIn('client_id', $clientIds)->whereNull('deleted_at')->select('id');
        $objects = MediaObject::where('status', 'active')->whereIn('media_asset_id', $assetIds);
        $statusCounts = MediaAsset::whereIn('client_id', $clientIds)->whereNull('deleted_at')->select('status')->selectRaw('COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return ['visible' => true, 'bytes' => (int) $objects->sum('bytes'), 'objects' => (int) $objects->count(), 'failed' => (int) ($statusCounts['failed'] ?? 0), 'processing' => (int) ($statusCounts['processing'] ?? 0), 'measured_at' => now()->toISOString(), 'drilldown' => 'storage'];
    }

    private function playback(User $actor, array $deviceIds, array $range): array
    {
        if (! $this->access->can($actor, 'playback.view') || $deviceIds === []) {
            return ['visible' => false, 'started' => null, 'completed' => null, 'failed' => null, 'by_client' => collect()];
        }
        $rows = TvPlayEvent::whereIn('tv_device_id', $deviceIds)->whereBetween('occurred_at', [$range['from'], $range['to']])->select('client_id', 'event_type')->selectRaw('COUNT(*) as total')->groupBy('client_id', 'event_type')->get();
        $byClient = $rows->groupBy('client_id')->map(fn ($events): array => ['client_id' => (int) $events->first()->client_id, 'started' => (int) $events->where('event_type', 'started')->sum('total'), 'completed' => (int) $events->where('event_type', 'completed')->sum('total'), 'failed' => (int) $events->where('event_type', 'failed')->sum('total')])->values();

        return ['visible' => true, 'started' => (int) $rows->where('event_type', 'started')->sum('total'), 'completed' => (int) $rows->where('event_type', 'completed')->sum('total'), 'failed' => (int) $rows->where('event_type', 'failed')->sum('total'), 'by_client' => $byClient];
    }

    private function charts(array $clientIds, array $deviceIds, array $range, User $actor): array
    {
        $newClients = Client::whereIn('id', $clientIds)->whereBetween('created_at', [$range['from'], $range['to']])->selectRaw('DATE(created_at) as day')->selectRaw('COUNT(*) as value')->groupBy('day')->orderBy('day')->get()->map(fn ($row): array => ['day' => $row->day, 'value' => (int) $row->value])->values();
        $playback = $this->access->can($actor, 'playback.view') && $deviceIds !== []
            ? TvPlayEvent::whereIn('tv_device_id', $deviceIds)->whereBetween('occurred_at', [$range['from'], $range['to']])->selectRaw('DATE(occurred_at) as day, event_type')->selectRaw('COUNT(*) as value')->groupBy('day', 'event_type')->orderBy('day')->get()->map(fn ($row): array => ['day' => $row->day, 'event_type' => $row->event_type, 'value' => (int) $row->value])->values()
            : collect();
        $sessions = $deviceIds !== [] ? DB::table('tv_sessions')->whereIn('tv_device_id', $deviceIds)->whereBetween('started_at', [$range['from'], $range['to']])->selectRaw('DATE(started_at) as day')->selectRaw('COUNT(*) as value')->groupBy('day')->orderBy('day')->get()->map(fn ($row): array => ['day' => $row->day, 'value' => (int) $row->value])->values() : collect();
        $payments = $this->access->can($actor, 'invoices.view') ? DB::table('payments')->join('invoices', 'invoices.id', '=', 'payments.invoice_id')->whereIn('invoices.client_id', $clientIds)->whereNotNull('payments.confirmed_at')->whereBetween('payments.confirmed_at', [$range['from'], $range['to']])->selectRaw('DATE(payments.confirmed_at) as day')->selectRaw('SUM(payments.amount_cents) as value_cents')->groupBy('day')->orderBy('day')->get()->map(fn ($row): array => ['day' => $row->day, 'value_cents' => (int) $row->value_cents])->values() : collect();

        return ['new_clients' => $newClients, 'playback' => $playback, 'tv_sessions' => $sessions, 'payments' => $payments];
    }

    private function topClients($clients, $tvRows, $playbackByClient): array
    {
        $byClient = collect($tvRows)->groupBy('client_id');

        return $clients->map(function (Client $client) use ($byClient, $playbackByClient): array {
            $devices = $byClient->get($client->id, collect());
            $online = $devices->filter(fn (TvDevice $device): bool => $this->connectionStatus($device->state?->last_seen_at) === 'online')->count();
            $play = collect($playbackByClient)->firstWhere('client_id', $client->id);

            return ['client_id' => $client->id, 'client_name' => $client->name, 'registered_tvs' => $devices->count(), 'online_tvs' => $online, 'completed_playbacks' => (int) ($play['completed'] ?? 0)];
        })->sortByDesc(fn (array $row): array => [$row['online_tvs'], $row['completed_playbacks']])->take(10)->values()->all();
    }

    private function clientQuery(User $actor, ?int $clientId): Builder
    {
        $query = $this->access->clients($actor);
        if ($clientId !== null) {
            $this->access->client($actor, (int) $clientId);
            $query->whereKey($clientId);
        }

        return $query;
    }

    private function overdueClientCount(array $clientIds, $now): int
    {
        return $clientIds === [] ? 0 : Invoice::whereIn('client_id', $clientIds)->whereIn('status', ['open', 'overdue'])->where('due_at', '<', $now)->distinct('client_id')->count('client_id');
    }

    private function range(array $filters): array
    {
        $days = $this->settingNumber('bi_days', 30);
        $from = filled($filters['from'] ?? null) ? CarbonImmutable::parse($filters['from'])->startOfDay() : now()->subDays($days - 1)->startOfDay();
        $to = filled($filters['to'] ?? null) ? CarbonImmutable::parse($filters['to'])->endOfDay() : now()->endOfDay();
        abort_if($from->greaterThan($to) || $from->diffInDays($to) > 366, 422, 'O período BI deve ser válido e ter no máximo 367 dias.');

        return ['from' => $from, 'to' => $to, 'days' => $from->diffInDays($to) + 1];
    }

    private function page($page, callable $map): array
    {
        return ['data' => $page->getCollection()->map($map)->values(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()];
    }

    private function connectionStatus($lastSeen): string
    {
        if (! $lastSeen) {
            return 'never_connected';
        }
        $age = now()->diffInSeconds($lastSeen);
        $heartbeat = $this->settingNumber('heartbeat_seconds', 60);
        $offline = $this->settingNumber('offline_seconds', 180);
        if ($age <= $heartbeat * 2) {
            return 'online';
        }
        if ($age <= $offline) {
            return 'delayed';
        }

        return 'offline';
    }

    private function settingNumber(string $key, int $fallback): int
    {
        $value = DB::table('settings')->where('key', $key)->value('value');

        return $value === null ? $fallback : (int) json_decode($value, true);
    }
}
