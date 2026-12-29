<?php

namespace App\Services;

use App\Models\BiAlert;
use App\Models\Invoice;
use App\Models\MediaAsset;
use App\Models\Subscription;
use App\Models\TvDevice;
use App\Models\TvPairing;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class BiAlertService
{
    private const GENERATED_TYPES = [
        'tv_pairing_pending', 'login_inactive', 'tv_offline', 'tv_delayed', 'tv_never_connected',
        'tv_no_content', 'tv_blocked', 'billing_overdue', 'media_processing_failed',
    ];

    public function __construct(private Access $access) {}

    public function sync(User $actor): void
    {
        $runAt = now();
        $fingerprints = [];
        $clientRows = $this->access->clients($actor)->get(['id', 'name', 'status', 'active']);
        $clientIds = $clientRows->pluck('id')->map(fn ($id): int => (int) $id)->all();

        if ($actor->client_id === null && $this->access->can($actor, 'tv.pair')) {
            TvPairing::query()->where('status', 'pending')->where('expires_at', '>', $runAt)->orderBy('id')->each(function (TvPairing $pairing) use (&$fingerprints, $runAt): void {
                $fingerprints[] = $this->upsert(
                    'pairing:'.$pairing->id,
                    null,
                    'tv_pairing_pending',
                    'info',
                    'Novo dispositivo aguardando aprovação',
                    'A TV exibiu o código '.$pairing->code_display.' e aguarda vinculação a um cliente e ponto.',
                    ['pairing_id' => $pairing->public_id, 'code' => $pairing->code_display, 'orientation' => $pairing->orientation, 'expires_at' => $pairing->expires_at?->toISOString()],
                    $runAt
                );
            });
        }

        if ($clientIds !== []) {
            $loginRows = DB::table('users')->whereIn('client_id', $clientIds)->whereNull('deleted_at')
                ->select('client_id')->selectRaw('MAX(last_login_at) as last_login_at')->groupBy('client_id')->get()->keyBy('client_id');
            $inactiveDays = $this->settingNumber('inactive_login_days', 7);
            $loginCutoff = $runAt->copy()->subDays($inactiveDays);
            foreach ($clientRows as $client) {
                $lastLogin = $loginRows->get($client->id)?->last_login_at;
                if ($lastLogin !== null && CarbonImmutable::parse($lastLogin)->isAfter($loginCutoff)) {
                    continue;
                }
                $fingerprints[] = $this->upsert(
                    'client:'.$client->id.':login_inactive',
                    (int) $client->id,
                    'login_inactive',
                    'warning',
                    'Cliente sem acesso recente ao painel',
                    $lastLogin === null ? 'Nenhum usuário deste cliente realizou login com sucesso.' : 'O último login bem-sucedido ocorreu há mais de '.$inactiveDays.' dias.',
                    ['client_name' => $client->name, 'last_login_at' => $lastLogin, 'threshold_days' => $inactiveDays],
                    $runAt
                );
            }

            $subscriptions = Subscription::query()->whereIn('client_id', $clientIds)->latest('id')->get()->groupBy('client_id')->map(fn ($items) => $items->first());
            TvDevice::query()->whereIn('client_id', $clientIds)->with(['state', 'credential', 'client:id,name,status,active'])->orderBy('id')->chunkById(200, function ($devices) use (&$fingerprints, $runAt, $subscriptions): void {
                foreach ($devices as $device) {
                    $connection = $this->connectionStatus($device->state?->last_seen_at);
                    if ($connection !== 'online') {
                        $type = $connection === 'never_connected' ? 'tv_never_connected' : ($connection === 'delayed' ? 'tv_delayed' : 'tv_offline');
                        $fingerprints[] = $this->upsert(
                            'tv:'.$device->id.':'.$type,
                            (int) $device->client_id,
                            $type,
                            $connection === 'offline' ? 'critical' : 'warning',
                            $type === 'tv_never_connected' ? 'TV nunca conectada' : ($type === 'tv_delayed' ? 'TV com comunicação atrasada' : 'TV offline'),
                            $device->name.' · '.$device->client?->name.' não envia heartbeat dentro do estado esperado.',
                            ['tv_device_id' => $device->id, 'tv_name' => $device->name, 'connection_status' => $connection, 'last_seen_at' => $device->state?->last_seen_at?->toISOString()],
                            $runAt
                        );
                    }

                    if ($connection !== 'offline' && ($device->state?->content_mode ?? 'neutral') === 'neutral') {
                        $fingerprints[] = $this->upsert(
                            'tv:'.$device->id.':tv_no_content',
                            (int) $device->client_id,
                            'tv_no_content',
                            'warning',
                            'TV sem conteúdo disponível',
                            $device->name.' está conectada, mas o player informa que não há conteúdo válido.',
                            ['tv_device_id' => $device->id, 'tv_name' => $device->name, 'last_seen_at' => $device->state?->last_seen_at?->toISOString()],
                            $runAt
                        );
                    }

                    $subscription = $subscriptions->get($device->client_id);
                    $blocked = $device->status !== 'active' || ! $device->credential || $device->credential->revoked_at !== null
                        || ! $device->client?->isOperational() || ($subscription && ! $subscription->isEntitled());
                    if ($blocked) {
                        $fingerprints[] = $this->upsert(
                            'tv:'.$device->id.':tv_blocked',
                            (int) $device->client_id,
                            'tv_blocked',
                            'critical',
                            'TV bloqueada ou sem autorização',
                            $device->name.' exige verificação de cadastro, credencial ou assinatura.',
                            ['tv_device_id' => $device->id, 'tv_name' => $device->name, 'inventory_status' => $device->status, 'authorization_status' => $device->state?->authorization_status],
                            $runAt
                        );
                    }
                }
            });

            if ($this->access->can($actor, 'invoices.view')) {
                Invoice::query()->whereIn('client_id', $clientIds)->whereIn('status', ['open', 'overdue'])->where('due_at', '<', $runAt)
                    ->select('client_id')->selectRaw('COUNT(*) as invoice_count')->selectRaw('SUM(amount_cents) as amount_cents')->groupBy('client_id')->get()->each(function ($row) use (&$fingerprints, $runAt, $clientRows): void {
                        $client = $clientRows->firstWhere('id', (int) $row->client_id);
                        $fingerprints[] = $this->upsert(
                            'client:'.$row->client_id.':billing_overdue',
                            (int) $row->client_id,
                            'billing_overdue',
                            'critical',
                            'Fatura vencida',
                            ($client?->name ?? 'Cliente').' possui '.$row->invoice_count.' fatura(s) vencida(s).',
                            ['invoice_count' => (int) $row->invoice_count, 'amount_cents' => (int) $row->amount_cents],
                            $runAt
                        );
                    });
            }

            if ($this->access->can($actor, 'media.view')) {
                MediaAsset::query()->whereIn('client_id', $clientIds)->where('status', 'failed')->whereNull('deleted_at')
                    ->select('client_id')->selectRaw('COUNT(*) as media_count')->groupBy('client_id')->get()->each(function ($row) use (&$fingerprints, $runAt, $clientRows): void {
                        $client = $clientRows->firstWhere('id', (int) $row->client_id);
                        $fingerprints[] = $this->upsert(
                            'client:'.$row->client_id.':media_processing_failed',
                            (int) $row->client_id,
                            'media_processing_failed',
                            'warning',
                            'Mídias com falha de processamento',
                            ($client?->name ?? 'Cliente').' possui '.$row->media_count.' mídia(s) que não podem ser publicadas.',
                            ['media_count' => (int) $row->media_count],
                            $runAt
                        );
                    });
            }
        }

        $query = $this->visible($actor)->whereIn('type', self::GENERATED_TYPES)->whereIn('status', ['open', 'acknowledged'])->where('last_detected_at', '<', $runAt);
        if ($fingerprints !== []) {
            $query->whereNotIn('fingerprint', array_values(array_unique($fingerprints)));
        }
        $query->update(['status' => 'resolved', 'resolved_at' => $runAt, 'updated_at' => $runAt]);
    }

    public function list(User $actor, array $filters): array
    {
        $query = $this->visible($actor)->with('client:id,name')->latest('last_detected_at');
        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }
        if (filled($filters['type'] ?? null)) {
            $query->where('type', $filters['type']);
        }
        if (filled($filters['severity'] ?? null)) {
            $query->where('severity', $filters['severity']);
        }
        $page = $query->paginate(30);

        return [
            'data' => $page->getCollection()->map(fn (BiAlert $alert): array => $this->present($alert))->values(),
            'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
            'summary' => $this->summary($actor),
        ];
    }

    public function summary(User $actor): array
    {
        $query = $this->visible($actor);

        return [
            'open' => (clone $query)->where('status', 'open')->count(),
            'acknowledged' => (clone $query)->where('status', 'acknowledged')->count(),
            'unread' => (clone $query)->whereNull('read_at')->whereIn('status', ['open', 'acknowledged'])->count(),
            'critical' => (clone $query)->where('severity', 'critical')->whereIn('status', ['open', 'acknowledged'])->count(),
        ];
    }

    public function markRead(User $actor, int $id): array
    {
        $this->access->require($actor, 'alert.read');
        $alert = $this->visible($actor)->findOrFail($id);
        $alert->forceFill(['read_at' => now(), 'read_by' => $actor->id])->save();
        Audit::record('bi.alert.read', $actor, $alert->client_id, 'bi_alert', $alert->id);

        return $this->present($alert->fresh('client'));
    }

    public function resolve(User $actor, int $id): array
    {
        $this->access->require($actor, 'alert.resolve');
        $alert = $this->visible($actor)->findOrFail($id);
        $alert->forceFill(['status' => 'resolved', 'resolved_at' => now(), 'resolved_by' => $actor->id, 'read_at' => $alert->read_at ?? now()])->save();
        Audit::record('bi.alert.resolved', $actor, $alert->client_id, 'bi_alert', $alert->id);

        return $this->present($alert->fresh('client'));
    }

    public function present(BiAlert $alert): array
    {
        return [
            'id' => $alert->id, 'public_id' => $alert->public_id, 'client_id' => $alert->client_id,
            'client_name' => $alert->client?->name, 'type' => $alert->type, 'severity' => $alert->severity,
            'status' => $alert->status, 'title' => $alert->title, 'message' => $alert->message, 'context' => $alert->context,
            'first_detected_at' => $alert->first_detected_at?->toISOString(), 'last_detected_at' => $alert->last_detected_at?->toISOString(),
            'read_at' => $alert->read_at?->toISOString(), 'resolved_at' => $alert->resolved_at?->toISOString(),
        ];
    }

    private function upsert(string $fingerprint, ?int $clientId, string $type, string $severity, string $title, string $message, array $context, $at): string
    {
        $alert = BiAlert::where('fingerprint', $fingerprint)->latest('id')->first();
        if (! $alert) {
            BiAlert::create([
                'public_id' => (string) Str::uuid(), 'client_id' => $clientId, 'type' => $type, 'severity' => $severity,
                'status' => 'open', 'fingerprint' => $fingerprint, 'title' => $title, 'message' => $message, 'context' => $context,
                'first_detected_at' => $at, 'last_detected_at' => $at,
            ]);
        } else {
            $alert->forceFill([
                'client_id' => $clientId, 'type' => $type, 'severity' => $severity, 'title' => $title, 'message' => $message,
                'context' => $context, 'last_detected_at' => $at, 'status' => $alert->status === 'resolved' ? 'open' : $alert->status,
                'resolved_at' => $alert->status === 'resolved' ? null : $alert->resolved_at, 'resolved_by' => $alert->status === 'resolved' ? null : $alert->resolved_by,
            ])->save();
        }

        return $fingerprint;
    }

    private function visible(User $actor): Builder
    {
        $query = BiAlert::query();
        if ($actor->client_id !== null) {
            return $query->where('client_id', $actor->client_id);
        }
        if ($actor->is_super_admin) {
            return $query;
        }

        $query->where(function ($scope) use ($actor): void {
            $scope->whereIn('client_id', $this->access->clients($actor)->select('clients.id'));
            if ($this->access->can($actor, 'tv.pair')) {
                $scope->orWhereNull('client_id');
            }
        });

        return $query;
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
