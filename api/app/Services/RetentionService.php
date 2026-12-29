<?php

namespace App\Services;

use App\Models\RetentionHold;
use App\Models\RetentionRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class RetentionService
{
    private const TARGETS = [
        'audit_log' => ['table' => 'audit_logs', 'id' => 'id', 'date' => 'created_at', 'setting' => 'audit_months', 'unit' => 'months'],
        'tv_session' => ['table' => 'tv_sessions', 'id' => 'id', 'date' => 'started_at', 'setting' => 'tv_session_days', 'unit' => 'days'],
        'tv_play_event' => ['table' => 'tv_play_events', 'id' => 'id', 'date' => 'occurred_at', 'setting' => 'playback_days', 'unit' => 'days'],
        'bi_playback_daily' => ['table' => 'bi_playback_daily', 'id' => 'id', 'date' => 'day', 'setting' => 'aggregate_months', 'unit' => 'months'],
    ];

    public function run(bool $apply, ?User $actor = null): array
    {
        $startedAt = now();
        $run = RetentionRun::create([
            'mode' => $apply ? 'apply' : 'dry_run',
            'status' => 'running',
            'actor_id' => $actor?->id,
            'started_at' => $startedAt,
        ]);

        try {
            $this->expireHolds();
            $counts = [];
            $heldCount = 0;
            foreach (self::TARGETS as $type => $target) {
                $cutoff = $this->cutoff($target['setting'], $target['unit']);
                [$count, $held] = $this->targetCount($type, $target, $cutoff);
                $counts[$type] = ['cutoff' => $cutoff->toISOString(), 'eligible' => $count, 'held' => $held];
                $heldCount += $held;
                if ($apply && $count > 0) {
                    $this->deleteTarget($type, $target, $cutoff);
                }
            }

            $result = [
                'id' => $run->id,
                'mode' => $run->mode,
                'status' => 'completed',
                'applied' => $apply,
                'held_count' => $heldCount,
                'counts' => $counts,
            ];
            $run->forceFill([
                'status' => 'completed',
                'held_count' => $heldCount,
                'counts' => $counts,
                'finished_at' => now(),
            ])->save();
            Audit::record('retention.run', $actor, entity: 'retention_run', id: $run->id, details: [
                'mode' => $run->mode,
                'held_count' => $heldCount,
                'counts' => $counts,
            ]);

            return $result;
        } catch (\Throwable $exception) {
            $run->forceFill(['status' => 'failed', 'error' => $exception->getMessage(), 'finished_at' => now()])->save();
            Audit::record('retention.run.failed', $actor, entity: 'retention_run', id: $run->id, details: ['message' => $exception->getMessage()], result: 'error');
            throw $exception;
        }
    }

    public function runs(User $actor): array
    {
        $page = RetentionRun::query()->latest('id')->paginate(30);

        return [
            'data' => $page->getCollection()->map(fn (RetentionRun $run): array => $this->presentRun($run))->values(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ];
    }

    public function holds(User $actor): array
    {
        $page = RetentionHold::query()->with(['creator:id,name', 'releaser:id,name'])->latest('id')->paginate(30);

        return [
            'data' => $page->getCollection()->map(fn (RetentionHold $hold): array => $this->presentHold($hold))->values(),
            'current_page' => $page->currentPage(),
            'last_page' => $page->lastPage(),
            'per_page' => $page->perPage(),
            'total' => $page->total(),
        ];
    }

    public function createHold(User $actor, array $data): array
    {
        $type = (string) $data['entity_type'];
        $target = self::TARGETS[$type] ?? null;
        abort_unless($target !== null, 422, 'Tipo de retenção inválido.');
        abort_unless(DB::table($target['table'])->where($target['id'], $data['entity_id'])->exists(), 404, 'Registro não encontrado.');
        abort_if(RetentionHold::query()->where('entity_type', $type)->where('entity_id', $data['entity_id'])->where('status', 'active')->exists(), 422, 'Este registro já possui retenção ativa.');

        $hold = RetentionHold::create([
            'entity_type' => $type,
            'entity_id' => (int) $data['entity_id'],
            'reason' => trim((string) $data['reason']),
            'status' => 'active',
            'created_by' => $actor->id,
            'expires_at' => $data['expires_at'] ?? null,
        ]);
        Audit::record('retention.hold.created', $actor, entity: 'retention_hold', id: $hold->id, details: [
            'entity_type' => $type,
            'entity_id' => $hold->entity_id,
        ]);

        return $this->presentHold($hold->load(['creator:id,name']));
    }

    public function releaseHold(User $actor, int $id): array
    {
        $hold = RetentionHold::query()->findOrFail($id);
        $hold->forceFill(['status' => 'released', 'released_by' => $actor->id, 'released_at' => now()])->save();
        Audit::record('retention.hold.released', $actor, entity: 'retention_hold', id: $hold->id);

        return $this->presentHold($hold->fresh(['creator:id,name', 'releaser:id,name']));
    }

    public static function validationRules(): array
    {
        return [
            'entity_type' => ['required', Rule::in(array_keys(self::TARGETS))],
            'entity_id' => ['required', 'integer', 'min:1'],
            'reason' => ['required', 'string', 'min:5', 'max:2000'],
            'expires_at' => ['nullable', 'date', 'after:now'],
        ];
    }

    private function targetCount(string $type, array $target, CarbonImmutable $cutoff): array
    {
        $query = DB::table($target['table'])->where($target['date'], '<', $cutoff);
        $this->withoutHeld($query, $type, $target['table'].'.'.$target['id']);
        $eligible = (int) $query->count();
        $heldQuery = DB::table($target['table'])->where($target['date'], '<', $cutoff);
        $heldQuery->whereExists(function ($hold) use ($type, $target): void {
            $hold->select(DB::raw(1))->from('retention_holds as rh')
                ->where('rh.entity_type', $type)
                ->where('rh.status', 'active')
                ->where(function ($expires): void {
                    $expires->whereNull('rh.expires_at')->orWhere('rh.expires_at', '>', now());
                })
                ->whereColumn('rh.entity_id', $target['table'].'.'.$target['id']);
        });

        return [$eligible, (int) $heldQuery->count()];
    }

    private function deleteTarget(string $type, array $target, CarbonImmutable $cutoff): void
    {
        $query = DB::table($target['table'])->where($target['date'], '<', $cutoff);
        $this->withoutHeld($query, $type, $target['table'].'.'.$target['id']);
        $query->orderBy($target['id'])->chunkById(500, function ($rows) use ($target): void {
            DB::table($target['table'])->whereIn($target['id'], $rows->pluck($target['id']))->delete();
        }, $target['id']);
    }

    private function withoutHeld($query, string $type, string $entityColumn): void
    {
        $query->whereNotExists(function ($hold) use ($type, $entityColumn): void {
            $hold->select(DB::raw(1))->from('retention_holds as rh')
                ->where('rh.entity_type', $type)
                ->where('rh.status', 'active')
                ->where(function ($expires): void {
                    $expires->whereNull('rh.expires_at')->orWhere('rh.expires_at', '>', now());
                })
                ->whereColumn('rh.entity_id', $entityColumn);
        });
    }

    private function expireHolds(): void
    {
        RetentionHold::query()->where('status', 'active')->whereNotNull('expires_at')->where('expires_at', '<=', now())
            ->update(['status' => 'expired', 'updated_at' => now()]);
    }

    private function cutoff(string $setting, string $unit): CarbonImmutable
    {
        $amount = $this->settingNumber($setting);

        return $unit === 'days' ? CarbonImmutable::now()->subDays($amount) : CarbonImmutable::now()->subMonths($amount);
    }

    private function settingNumber(string $key): int
    {
        $value = DB::table('settings')->where('key', $key)->value('value');

        return max(1, (int) json_decode((string) $value, true));
    }

    private function presentRun(RetentionRun $run): array
    {
        return [
            'id' => $run->id, 'mode' => $run->mode, 'status' => $run->status, 'actor_id' => $run->actor_id,
            'started_at' => $run->started_at?->toISOString(), 'finished_at' => $run->finished_at?->toISOString(),
            'held_count' => $run->held_count, 'counts' => $run->counts, 'error' => $run->status === 'failed' ? $run->error : null,
        ];
    }

    private function presentHold(RetentionHold $hold): array
    {
        return [
            'id' => $hold->id, 'entity_type' => $hold->entity_type, 'entity_id' => $hold->entity_id,
            'reason' => $hold->reason, 'status' => $hold->status, 'expires_at' => $hold->expires_at?->toISOString(),
            'created_at' => $hold->created_at?->toISOString(), 'released_at' => $hold->released_at?->toISOString(),
            'created_by' => $hold->creator?->name, 'released_by' => $hold->releaser?->name,
        ];
    }
}
