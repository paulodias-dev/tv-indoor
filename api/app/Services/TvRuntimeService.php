<?php

namespace App\Services;

use App\Models\Advertisement;
use App\Models\Client;
use App\Models\MediaAsset;
use App\Models\TvCommand;
use App\Models\TvDevice;
use App\Models\TvPlayEvent;
use App\Models\TvSession;
use App\Models\TvState;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class TvRuntimeService
{
    public function __construct(private Access $access, private ManifestService $manifest) {}

    public function device(Request $request): TvDevice
    {
        $device = $request->attributes->get('tv_device');
        abort_unless($device instanceof TvDevice, 401, 'Credencial de TV ausente.');

        return $device;
    }

    public function startSession(TvDevice $device, Request $request, array $data): array
    {
        TvSession::where('tv_device_id', $device->id)->where('status', 'open')->update([
            'status' => 'closed', 'ended_at' => now(), 'close_reason' => 'replaced', 'updated_at' => now(),
        ]);
        $session = TvSession::create([
            'public_id' => (string) Str::uuid(), 'tv_device_id' => $device->id, 'client_id' => $device->client_id,
            'status' => 'open', 'started_at' => now(), 'last_seen_at' => now(), 'orientation' => $device->orientation,
            'app_version' => $data['app_version'] ?? null, 'browser' => $data['browser'] ?? null,
            'ip_address' => $request->ip(), 'user_agent' => Str::limit((string) $request->userAgent(), 1000),
        ]);
        $this->touchState($device, $request, ['connectivity_status' => 'online', 'playback_status' => 'waiting', 'content_mode' => 'neutral']);

        return ['session_id' => $session->public_id, 'started_at' => $session->started_at->toISOString()];
    }

    public function endSession(TvDevice $device, array $data): array
    {
        $session = $this->session($device, $data['session_id'] ?? null);
        if ($session) {
            $session->forceFill(['status' => 'closed', 'ended_at' => now(), 'close_reason' => $data['reason'] ?? 'closed'])->save();
        }

        return ['closed' => (bool) $session];
    }

    public function manifest(TvDevice $device): array
    {
        $point = $device->point()->with('unit')->firstOrFail();
        $manifest = $this->manifest->build($device->client()->firstOrFail(), $device->orientation, $point->unit_id, $point->id, $device->id, true);
        $this->touchState($device, null, [
            'last_manifest_at' => now(), 'manifest_revision' => $manifest['revision'], 'content_mode' => $manifest['mode'],
            'orientation' => $device->orientation,
        ]);

        return [
            'device_id' => $device->id, 'revision' => $manifest['revision'], 'server_time' => $manifest['server_time'],
            'orientation' => $manifest['orientation'], 'authorization_until' => $manifest['authorization_until'],
            'items' => $manifest['items'], 'fallback' => $manifest['fallback'], 'mode' => $manifest['mode'],
            'compatibility' => ['schema' => '1.0', 'player_api' => 'v1'],
            'poll_after_seconds' => $this->settingNumber('heartbeat_seconds', 60),
        ];
    }

    public function heartbeat(TvDevice $device, Request $request, array $data): array
    {
        $fields = [
            'connectivity_status' => 'online', 'last_seen_at' => now(), 'last_heartbeat_at' => now(),
            'playback_status' => $data['playback_status'] ?? 'waiting', 'content_mode' => $data['content_mode'] ?? 'neutral',
            'manifest_revision' => $data['manifest_revision'] ?? null, 'current_advertisement_id' => $data['current_ad_id'] ?? null,
            'current_media_id' => $data['current_media_id'] ?? null, 'orientation' => $device->orientation,
            'app_version' => $data['app_version'] ?? null, 'browser' => $data['browser'] ?? null,
            'ip_address' => $request->ip(), 'user_agent' => Str::limit((string) $request->userAgent(), 1000),
            'error_code' => $data['error_code'] ?? null, 'error_message' => filled($data['error_message'] ?? null) ? Str::limit($data['error_message'], 500) : null,
        ];
        $state = $this->touchState($device, $request, $fields);
        $session = $this->session($device, $data['session_id'] ?? null);
        $session?->forceFill(['last_seen_at' => now()])->save();

        return [
            'server_time' => now()->toISOString(), 'connectivity_status' => 'online',
            'authorization_status' => $this->authorizationStatus($device),
            'next_heartbeat_seconds' => $this->settingNumber('heartbeat_seconds', 60),
            'state_id' => $state->id,
        ];
    }

    public function commands(TvDevice $device): array
    {
        TvCommand::where('tv_device_id', $device->id)->where('status', 'queued')->where('expires_at', '<=', now())->update(['status' => 'expired', 'updated_at' => now()]);
        $commands = TvCommand::where('tv_device_id', $device->id)->where('status', 'queued')->where('expires_at', '>', now())->orderBy('id')->limit(20)->get();
        foreach ($commands as $command) {
            $command->forceFill(['delivered_at' => $command->delivered_at ?? now(), 'delivery_attempts' => $command->delivery_attempts + 1])->saveQuietly();
        }

        return ['commands' => $commands->map(fn (TvCommand $command): array => $this->presentCommand($command))->values(), 'server_time' => now()->toISOString()];
    }

    public function acknowledge(TvDevice $device, int $id, array $data): array
    {
        $command = $device->commands()->whereKey($id)->firstOrFail();
        if ($command->status === 'queued' && $command->expires_at->isPast()) {
            $command->forceFill(['status' => 'expired'])->save();
        }
        if ($command->status !== 'queued') {
            return $this->presentCommand($command);
        }
        $status = $data['status'] === 'failed' ? 'failed' : 'acknowledged';
        $command->forceFill([
            'status' => $status, 'acknowledged_at' => now(), 'result' => $data['result'] ?? null,
            'error_code' => $data['error_code'] ?? null, 'error_message' => filled($data['error_message'] ?? null) ? Str::limit($data['error_message'], 500) : null,
        ])->save();

        return $this->presentCommand($command);
    }

    public function playbackEvents(TvDevice $device, array $events): array
    {
        $accepted = 0;
        $duplicates = 0;
        DB::transaction(function () use ($device, $events, &$accepted, &$duplicates): void {
            foreach ($events as $event) {
                if (TvPlayEvent::where('tv_device_id', $device->id)->where('event_id', $event['event_id'])->exists()) {
                    $duplicates++;
                    continue;
                }
                $ad = null;
                if (! empty($event['ad_id'])) {
                    $ad = Advertisement::whereKey($event['ad_id'])->where('client_id', $device->client_id)->first();
                    abort_unless($ad, 422, 'Publicidade fora do escopo da TV.');
                }
                $media = null;
                if (! empty($event['media_id'])) {
                    $media = MediaAsset::whereKey($event['media_id'])->where(fn ($q) => $q->where('client_id', $device->client_id)->orWhereNull('client_id'))->first();
                    abort_unless($media, 422, 'Mídia fora do escopo da TV.');
                }
                $session = $this->session($device, $event['session_id'] ?? null);
                TvPlayEvent::create([
                    'tv_device_id' => $device->id, 'client_id' => $device->client_id, 'tv_session_id' => $session?->id,
                    'advertisement_id' => $ad?->id, 'media_asset_id' => $media?->id, 'event_id' => $event['event_id'],
                    'event_type' => $event['event_type'], 'occurred_at' => CarbonImmutable::parse($event['occurred_at']),
                    'received_at' => now(), 'duration_ms' => $event['duration_ms'] ?? null,
                    'payload' => array_filter(['error_code' => $event['error_code'] ?? null]),
                ]);
                if ($media && in_array($event['event_type'], ['started', 'completed'], true)) {
                    $media->forceFill(['last_played_at' => CarbonImmutable::parse($event['occurred_at'])])->saveQuietly();
                }
                $accepted++;
            }
            if ($accepted > 0) {
                $this->touchState($device, null, ['last_event_at' => now()]);
            }
        });

        return ['accepted' => $accepted, 'duplicates' => $duplicates, 'server_time' => now()->toISOString()];
    }

    public function monitor(User $actor, array $filters): array
    {
        $query = $this->visibleDevices($actor)->with([
            'client:id,name,status,active', 'client.subscriptions:id,client_id,status,limits',
            'point:id,name,unit_id', 'point.unit:id,name', 'credential', 'state.advertisement:id,title',
        ]);
        if (! empty($filters['client_id'])) {
            $query->where('client_id', $filters['client_id']);
        }
        if (! empty($filters['status'])) {
            $query->where('status', $filters['status']);
        }
        if (! empty($filters['connection_status'])) {
            $heartbeat = $this->settingNumber('heartbeat_seconds', 60);
            $offline = $this->settingNumber('offline_seconds', 180);
            $status = $filters['connection_status'];
            if ($status === 'never_connected') {
                $query->whereHas('state', fn ($state) => $state->whereNull('last_seen_at'));
            } elseif ($status === 'online') {
                $query->whereHas('state', fn ($state) => $state->where('last_seen_at', '>=', now()->subSeconds($heartbeat * 2)));
            } elseif ($status === 'delayed') {
                $query->whereHas('state', fn ($state) => $state->whereBetween('last_seen_at', [now()->subSeconds($offline), now()->subSeconds($heartbeat * 2)]));
            } elseif ($status === 'offline') {
                $query->whereHas('state', fn ($state) => $state->where('last_seen_at', '<', now()->subSeconds($offline)));
            }
        }
        if (filled($filters['q'] ?? null)) {
            $term = trim($filters['q']);
            $query->where('name', 'like', '%'.$term.'%');
        }
        $page = $query->orderBy('name')->paginate(25);
        $page->setCollection($page->getCollection()->map(fn (TvDevice $device): array => $this->presentMonitor($device)));

        return [
            'data' => $page->items(), 'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(), 'total' => $page->total(), 'summary' => $this->summary($actor),
        ];
    }

    public function show(User $actor, TvDevice $device): array
    {
        $this->access->client($actor, $device->client_id);
        $device->load(['client:id,name,status,active', 'client.subscriptions:id,client_id,status,limits', 'point.unit', 'credential', 'state.advertisement:id,title']);

        return [
            'device' => $this->presentMonitor($device),
            'sessions' => $device->sessions()->latest('id')->limit(10)->get()->map(fn (TvSession $session): array => ['id' => $session->public_id, 'status' => $session->status, 'started_at' => $session->started_at?->toISOString(), 'last_seen_at' => $session->last_seen_at?->toISOString(), 'ended_at' => $session->ended_at?->toISOString(), 'close_reason' => $session->close_reason])->values(),
            'events' => $device->playEvents()->latest('occurred_at')->limit(20)->get()->map(fn (TvPlayEvent $event): array => ['event_id' => $event->event_id, 'event_type' => $event->event_type, 'advertisement_id' => $event->advertisement_id, 'media_asset_id' => $event->media_asset_id, 'occurred_at' => $event->occurred_at?->toISOString(), 'received_at' => $event->received_at?->toISOString()])->values(),
            'commands' => $device->commands()->whereIn('status', ['queued', 'delivered'])->latest('id')->limit(20)->get()->map(fn (TvCommand $command): array => $this->presentCommand($command))->values(),
        ];
    }

    public function queueCommand(User $actor, TvDevice $device, string $type, array $payload): array
    {
        $client = $this->access->client($actor, $device->client_id);
        $permission = match ($type) { 'play' => 'tv.play', 'pause' => 'tv.pause', 'sync' => 'tv.sync', default => null };
        abort_unless($permission, 422, 'Comando inválido.');
        $this->access->require($actor, $permission);
        abort_if($device->status !== 'active', 409, 'A TV não está ativa.');
        $key = 'tv:'.$device->id.':'.($payload['idempotency_key'] ?? (string) Str::uuid());
        $command = TvCommand::firstOrCreate(
            ['idempotency_key' => $key],
            [
                'public_id' => (string) Str::uuid(), 'tv_device_id' => $device->id, 'client_id' => $client->id,
                'command_type' => $type, 'status' => 'queued', 'payload' => array_diff_key($payload, ['idempotency_key' => true]),
                'requested_by' => $actor->id, 'requested_at' => now(), 'expires_at' => now()->addMinutes((int) config('indoor.tv.command_expiration_minutes', 15)),
            ]
        );
        if ($command->wasRecentlyCreated) {
            Audit::record('tv.command.queued', $actor, $client->id, 'tv_command', $command->id, ['command_type' => $type, 'tv_device_id' => $device->id]);
        }

        return $this->presentCommand($command);
    }

    public function presentMonitor(TvDevice $device): array
    {
        $state = $device->state;
        $connection = $this->connectionStatus($state?->last_seen_at);
        $authorization = $this->authorizationStatus($device);
        $subscription = $device->client?->subscriptions?->sortByDesc('id')->first();

        return [
            'id' => $device->id, 'name' => $device->name, 'client_id' => $device->client_id, 'client_name' => $device->client?->name,
            'client_status' => $device->client?->status, 'unit_id' => $device->point?->unit_id, 'unit_name' => $device->point?->unit?->name,
            'point_id' => $device->point_id, 'point_name' => $device->point?->name, 'orientation' => $device->orientation,
            'inventory_status' => $device->status, 'connection_status' => $connection, 'authorization_status' => $authorization,
            'playback_status' => $state?->playback_status ?? 'waiting', 'content_mode' => $state?->content_mode ?? 'neutral',
            'last_seen_at' => $state?->last_seen_at?->toISOString(), 'last_manifest_at' => $state?->last_manifest_at?->toISOString(),
            'manifest_revision' => $state?->manifest_revision, 'current_content' => $state?->advertisement ? ['id' => $state->advertisement->id, 'title' => $state->advertisement->title] : null,
            'last_error' => $state?->error_code ? ['code' => $state->error_code, 'message' => $state->error_message] : null,
            'credential_version' => $device->credential?->token_version, 'credential_revoked_at' => $device->credential?->revoked_at?->toISOString(),
            'contracted_tvs' => $subscription?->limits['tvs'] ?? null,
        ];
    }

    private function visibleDevices(User $actor): Builder
    {
        return TvDevice::query()->whereIn('client_id', $this->access->clients($actor)->select('clients.id'));
    }

    private function summary(User $actor): array
    {
        $devices = $this->visibleDevices($actor)->with(['client:id,name,status,active', 'client.subscriptions:id,client_id,status,limits', 'credential', 'state'])->get();
        $counts = ['registered' => $devices->count(), 'online' => 0, 'delayed' => 0, 'offline' => 0, 'never_connected' => 0, 'blocked' => 0, 'fallback' => 0, 'contracted' => 0];
        $byClient = [];
        foreach ($devices as $device) {
            $connection = $this->connectionStatus($device->state?->last_seen_at);
            $counts[$connection] = ($counts[$connection] ?? 0) + 1;
            if ($this->authorizationStatus($device) === 'blocked') {
                $counts['blocked']++;
            }
            if ($device->state?->content_mode === 'institutional') {
                $counts['fallback']++;
            }
            $clientId = $device->client_id;
            $byClient[$clientId] ??= ['client_id' => $clientId, 'client_name' => $device->client?->name, 'contracted' => $device->client?->subscriptions?->sortByDesc('id')->first()?->limits['tvs'] ?? null, 'registered' => 0, 'online' => 0, 'offline' => 0];
            $byClient[$clientId]['registered']++;
            if ($connection === 'online') {
                $byClient[$clientId]['online']++;
            }
            if (in_array($connection, ['offline', 'delayed'], true)) {
                $byClient[$clientId]['offline']++;
            }
        }
        $counts['by_client'] = array_values($byClient);

        return $counts;
    }

    private function touchState(TvDevice $device, ?Request $request, array $fields): TvState
    {
        $state = TvState::firstOrCreate(['tv_device_id' => $device->id], ['client_id' => $device->client_id]);
        if ($request) {
            $fields += ['ip_address' => $request->ip(), 'user_agent' => Str::limit((string) $request->userAgent(), 1000)];
        }
        $state->forceFill([...$fields, 'client_id' => $device->client_id])->save();

        return $state;
    }

    private function session(TvDevice $device, ?string $publicId): ?TvSession
    {
        if (! $publicId) {
            return null;
        }

        return $device->sessions()->where('public_id', $publicId)->where('status', 'open')->first();
    }

    private function authorizationStatus(TvDevice $device): string
    {
        if ($device->status === 'disabled') {
            return 'blocked';
        }
        if (! $device->credential || $device->credential->revoked_at !== null) {
            return 'unconfigured';
        }
        if (! $this->clientOperational($device->client)) {
            return 'blocked';
        }

        return 'authorized';
    }

    private function clientOperational(?Client $client): bool
    {
        if (! $client || ! $client->isOperational()) {
            return false;
        }
        $subscription = $client->subscriptions?->sortByDesc('id')->first() ?? $client->subscriptions()->latest('id')->first();

        return ! $subscription || $subscription->isEntitled();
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

    private function presentCommand(TvCommand $command): array
    {
        return [
            'id' => $command->id, 'command_id' => $command->public_id, 'command_type' => $command->command_type,
            'status' => $command->status, 'payload' => $command->payload ?? [], 'requested_at' => $command->requested_at?->toISOString(),
            'expires_at' => $command->expires_at?->toISOString(), 'acknowledged_at' => $command->acknowledged_at?->toISOString(),
            'result' => $command->result, 'error_code' => $command->error_code, 'error_message' => $command->error_message,
        ];
    }

    private function settingNumber(string $key, int $fallback): int
    {
        $value = DB::table('settings')->where('key', $key)->value('value');

        return $value === null ? $fallback : (int) json_decode($value, true);
    }
}
