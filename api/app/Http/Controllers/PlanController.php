<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use App\Models\PlanVersion;
use App\Services\Access;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PlanController extends Controller
{
    public function __construct(private Access $access) {}

    public function index(Request $request)
    {
        $actor = $request->user();
        $this->access->require($actor, 'plans.view');
        $query = Plan::with('currentVersion')->orderBy('id');
        if (! $actor->is_super_admin) {
            $query->where('active', true)->whereHas('currentVersion', fn ($q) => $q->where('active', true));
        }

        return response()->json(['data' => $query->get()->map(fn (Plan $plan) => $this->present($plan))]);
    }

    public function store(Request $request)
    {
        $actor = $request->user();
        $this->access->require($actor, 'plans.create');
        $data = $this->versionData($request, true);
        $code = $request->validate(['code' => 'required|string|max:80|alpha_dash|unique:plans,code'])['code'];
        $plan = DB::transaction(function () use ($actor, $code, $data): Plan {
            $plan = Plan::create(['code' => strtolower($code), 'active' => true]);
            $plan->versions()->create([...$data, 'version' => 1, 'effective_from' => now(), 'active' => true]);
            Audit::record('plans.create', $actor, details: ['plan_id' => $plan->id, 'version' => 1]);

            return $plan->fresh('currentVersion');
        });

        return response()->json($this->present($plan), 201);
    }

    public function update(Request $request, int $id)
    {
        $actor = $request->user();
        $this->access->require($actor, 'plans.update');
        $plan = Plan::with('currentVersion')->findOrFail($id);
        $data = $this->versionData($request, true);
        $version = DB::transaction(function () use ($actor, $plan, $data): PlanVersion {
            $locked = Plan::lockForUpdate()->with('currentVersion')->findOrFail($plan->id);
            $next = ((int) ($locked->currentVersion?->version ?? 0)) + 1;
            $version = $locked->versions()->create([...$data, 'version' => $next, 'effective_from' => now(), 'active' => true]);
            Audit::record('plans.update', $actor, details: ['plan_id' => $locked->id, 'version' => $next]);

            return $version;
        });

        return response()->json($this->present($plan->fresh('currentVersion')) + ['new_version_id' => $version->id]);
    }

    public function duplicate(Request $request, int $id)
    {
        $actor = $request->user();
        $this->access->require($actor, 'plans.duplicate');
        $plan = Plan::with('currentVersion')->findOrFail($id);
        abort_unless($plan->currentVersion, 409, 'O plano não possui uma versão para duplicar.');
        $data = $request->validate(['code' => 'required|string|max:80|alpha_dash|unique:plans,code', 'name' => 'sometimes|string|max:120']);
        $copy = DB::transaction(function () use ($actor, $plan, $data): Plan {
            $copy = Plan::create(['code' => strtolower($data['code']), 'active' => true]);
            $copy->versions()->create([
                ...$plan->currentVersion->only(['description', 'price_cents', 'currency', 'billing_period', 'period_days', 'max_tvs', 'max_users', 'max_media', 'storage_bytes', 'features']),
                'name' => $data['name'] ?? $plan->currentVersion->name,
                'version' => 1, 'effective_from' => now(), 'active' => true,
            ]);
            Audit::record('plans.duplicate', $actor, details: ['source_plan_id' => $plan->id, 'plan_id' => $copy->id]);

            return $copy->fresh('currentVersion');
        });

        return response()->json($this->present($copy), 201);
    }

    public function status(Request $request, int $id)
    {
        $actor = $request->user();
        $this->access->require($actor, $request->boolean('active') ? 'plans.update' : 'plans.disable');
        $data = $request->validate(['active' => 'required|boolean']);
        $plan = Plan::findOrFail($id);
        $plan->update(['active' => $data['active']]);
        Audit::record($data['active'] ? 'plans.activate' : 'plans.disable', $actor, details: ['plan_id' => $plan->id]);

        return response()->json($this->present($plan->fresh('currentVersion')));
    }

    private function versionData(Request $request, bool $required): array
    {
        $data = $request->validate([
            'name' => [$required ? 'required' : 'sometimes', 'string', 'max:120'], 'description' => 'sometimes|nullable|string|max:2000',
            'price_cents' => [$required ? 'required' : 'sometimes', 'integer', 'min:0', 'max:999999999999'],
            'currency' => 'sometimes|string|size:3', 'billing_period' => [$required ? 'required' : 'sometimes', 'in:monthly,quarterly,yearly,custom'],
            'period_days' => 'sometimes|nullable|integer|min:1|max:3650', 'max_tvs' => 'sometimes|nullable|integer|min:1|max:1000000',
            'max_users' => 'sometimes|nullable|integer|min:1|max:1000000', 'max_media' => 'sometimes|nullable|integer|min:1|max:1000000',
            'storage_bytes' => 'sometimes|nullable|integer|min:1|max:109951162777600', 'features' => 'sometimes|nullable|array',
        ]);
        $data['currency'] = strtoupper($data['currency'] ?? 'BRL');
        if (($data['billing_period'] ?? null) === 'custom' && empty($data['period_days'])) {
            throw ValidationException::withMessages(['period_days' => ['Informe os dias do período personalizado.']]);
        }
        if (($data['billing_period'] ?? null) !== 'custom') {
            $data['period_days'] = null;
        }

        return $data;
    }

    private function present(Plan $plan): array
    {
        $version = $plan->currentVersion;

        return ['id' => $plan->id, 'code' => $plan->code, 'active' => $plan->active, 'current_version' => $version ? [
            'id' => $version->id, 'version' => $version->version, 'name' => $version->name, 'description' => $version->description,
            'price_cents' => $version->price_cents, 'currency' => $version->currency, 'billing_period' => $version->billing_period,
            'period_days' => $version->period_days, 'max_tvs' => $version->max_tvs, 'max_users' => $version->max_users,
            'max_media' => $version->max_media, 'storage_bytes' => $version->storage_bytes, 'features' => $version->features ?? [],
            'effective_from' => $version->effective_from?->toISOString(),
        ] : null];
    }
}
