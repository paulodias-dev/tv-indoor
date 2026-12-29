<?php

namespace App\Services;

use App\Models\BillingProfile;
use App\Models\Client;
use App\Models\Invoice;
use App\Models\PlanVersion;
use App\Models\Subscription;
use App\Support\TaxId;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class SubscriptionService
{
    public function create(Client $client, PlanVersion $version, CarbonImmutable $dueAt, string $status = 'pending'): Subscription
    {
        return DB::transaction(function () use ($client, $version, $dueAt, $status): Subscription {
            $client = Client::with('billingProfile')->lockForUpdate()->findOrFail($client->id);
            abort_if($status === 'active' && ! $client->billingProfile?->isComplete(), 422, 'Complete o perfil de faturamento antes de ativar a assinatura.');
            abort_if($client->subscriptions()->whereIn('status', ['pending', 'active', 'grace'])->lockForUpdate()->exists(), 409, 'O cliente já possui uma assinatura em andamento.');
            $version = PlanVersion::query()->whereKey($version->id)->where('active', true)->lockForUpdate()->firstOrFail();
            $snapshot = $this->snapshot($version);
            $subscription = $client->subscriptions()->create([
                'plan_id' => $version->plan_id,
                'plan_version_id' => $version->id,
                'status' => $status,
                'price_cents' => $version->price_cents,
                'currency' => $version->currency,
                'billing_period' => $version->billing_period,
                'period_days' => $version->period_days,
                'limits' => $snapshot['limits'],
                'features' => $version->features,
                'starts_at' => $status === 'active' ? now() : null,
                'next_due_at' => $dueAt,
            ]);
            $this->createInvoice($subscription, $dueAt);
            if ($status === 'active') {
                $client->forceFill(['active' => true, 'status' => 'active'])->save();
            }

            return $subscription->fresh(['plan', 'planVersion', 'invoices']);
        });
    }

    public function createInvoice(Subscription $subscription, CarbonImmutable $dueAt, ?string $idempotencyKey = null): Invoice
    {
        $idempotencyKey ??= sprintf('subscription:%d:%s', $subscription->id, $dueAt->utc()->format('Y-m-d'));
        $existing = Invoice::where('idempotency_key', $idempotencyKey)->first();
        if ($existing) {
            return $existing;
        }

        return Invoice::create([
            'client_id' => $subscription->client_id,
            'subscription_id' => $subscription->id,
            'number' => 'INV-'.now('UTC')->format('Ymd').'-'.Str::upper(Str::random(8)),
            'idempotency_key' => $idempotencyKey,
            'status' => 'open',
            'amount_cents' => $subscription->price_cents,
            'currency' => $subscription->currency,
            'due_at' => $dueAt,
        ]);
    }

    public function activate(Subscription $subscription): Subscription
    {
        abort_if(! $subscription->client->billingProfile?->isComplete(), 422, 'Complete o perfil de faturamento antes de ativar a assinatura.');
        $subscription->forceFill(['status' => 'active', 'starts_at' => $subscription->starts_at ?? now(), 'grace_until' => null, 'suspended_at' => null])->save();
        $subscription->client->forceFill(['active' => true, 'status' => 'active'])->save();

        return $subscription->fresh(['plan', 'planVersion', 'invoices']);
    }

    public function changeStatus(Subscription $subscription, string $status): Subscription
    {
        if ($status === 'active') {
            return $this->activate($subscription);
        }
        abort_if(! in_array($status, ['suspended', 'cancelled'], true), 422, 'Status de assinatura inválido.');
        $subscription->forceFill([
            'status' => $status,
            'suspended_at' => $status === 'suspended' ? now() : $subscription->suspended_at,
            'cancelled_at' => $status === 'cancelled' ? now() : $subscription->cancelled_at,
        ])->save();

        return $subscription->fresh(['plan', 'planVersion', 'invoices']);
    }

    public function snapshot(PlanVersion $version): array
    {
        return [
            'version' => $version->version,
            'name' => $version->name,
            'price_cents' => $version->price_cents,
            'currency' => $version->currency,
            'billing_period' => $version->billing_period,
            'period_days' => $version->period_days,
            'limits' => $version->limits(),
            'features' => $version->features ?? [],
        ];
    }

    public function billingProfileComplete(Client $client): bool
    {
        return $client->billingProfile instanceof BillingProfile
            && TaxId::valid($client->billingProfile->tax_id)
            && $client->billingProfile->isComplete();
    }
}
