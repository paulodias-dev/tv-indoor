<?php

namespace App\Http\Controllers;

use App\Models\PlanVersion;
use App\Models\Subscription;
use App\Services\Access;
use App\Services\Audit;
use App\Services\SubscriptionService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;

final class SubscriptionController extends Controller
{
    public function __construct(private Access $access, private SubscriptionService $service) {}

    public function index(Request $request)
    {
        $actor = $request->user();
        $this->access->require($actor, 'subscriptions.view');
        $query = Subscription::with(['client:id,name', 'plan:id,code', 'planVersion:id,plan_id,version,name'])->whereIn('client_id', $this->access->clients($actor)->select('clients.id'));
        if ($request->filled('status')) {
            $query->where('status', $request->validate(['status' => 'in:pending,active,grace,suspended,cancelled,ended'])['status']);
        }

        return $query->latest('id')->paginate(25);
    }

    public function store(Request $request, int $clientId)
    {
        $actor = $request->user();
        $this->access->require($actor, 'subscriptions.manage');
        $client = $this->access->client($actor, $clientId);
        $data = $request->validate(['plan_version_id' => 'required|integer', 'due_at' => 'required|date', 'status' => 'sometimes|in:pending,active']);
        $version = PlanVersion::with('plan')->whereKey($data['plan_version_id'])->whereHas('plan', fn ($q) => $q->where('active', true))->firstOrFail();
        abort_unless($version->active, 422, 'A versão do plano está inativa.');
        $subscription = $this->service->create($client, $version, CarbonImmutable::parse($data['due_at'])->utc(), $data['status'] ?? 'pending');
        Audit::record('subscriptions.create', $actor, $client->id, 'subscription', $subscription->id, ['plan_version_id' => $version->id]);

        return response()->json($this->present($subscription), 201);
    }

    public function status(Request $request, int $id)
    {
        $actor = $request->user();
        $data = $request->validate(['status' => 'required|in:active,suspended,cancelled']);
        $subscription = Subscription::with('client')->findOrFail($id);
        $this->access->client($actor, $subscription->client_id);
        $this->access->require($actor, 'subscriptions.manage');
        $subscription = $this->service->changeStatus($subscription, $data['status']);
        Audit::record('subscriptions.status', $actor, $subscription->client_id, 'subscription', $subscription->id, ['status' => $data['status']]);

        return response()->json($this->present($subscription));
    }

    private function present(Subscription $subscription): array
    {
        return ['id' => $subscription->id, 'client_id' => $subscription->client_id, 'client_name' => $subscription->client?->name,
            'plan_id' => $subscription->plan_id, 'plan_version_id' => $subscription->plan_version_id, 'plan_name' => $subscription->planVersion?->name,
            'status' => $subscription->status, 'price_cents' => $subscription->price_cents, 'currency' => $subscription->currency,
            'billing_period' => $subscription->billing_period, 'period_days' => $subscription->period_days, 'limits' => $subscription->limits ?? [],
            'starts_at' => $subscription->starts_at?->toISOString(), 'next_due_at' => $subscription->next_due_at?->toISOString(),
            'grace_until' => $subscription->grace_until?->toISOString(), 'suspended_at' => $subscription->suspended_at?->toISOString(),
            'cancelled_at' => $subscription->cancelled_at?->toISOString(), 'invoices' => $subscription->relationLoaded('invoices') ? $subscription->invoices->map(fn ($i) => $i->publicData()) : []];
    }
}
