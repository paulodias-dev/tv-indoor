<?php

namespace App\Services;

use App\Models\BillingNotification;
use App\Models\Invoice;
use App\Notifications\BillingReminderNotification;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

final class BillingProcessor
{
    public function process(): array
    {
        $now = CarbonImmutable::now('UTC');
        $noticeDays = $this->setting('billing_notice_days', 5);
        $graceDays = $this->setting('billing_grace_days', 5);
        $intermediateDay = $this->setting('billing_intermediate_notice_day', 0);
        $queued = 0;
        $suspended = 0;
        Invoice::with(['client.billingProfile', 'subscription'])->whereIn('status', ['open', 'overdue'])->orderBy('id')->chunkById(100, function ($invoices) use ($now, $noticeDays, $graceDays, $intermediateDay, &$queued, &$suspended): void {
            foreach ($invoices as $invoice) {
                if ($invoice->status === 'open' && $now->greaterThanOrEqualTo($invoice->due_at->subDays($noticeDays))) {
                    $queued += $this->notifyOnce($invoice, 'before_due', $invoice->due_at->subDays($noticeDays));
                }
                if ($now->greaterThanOrEqualTo($invoice->due_at)) {
                    $invoice->forceFill(['status' => 'overdue'])->save();
                    $subscription = $invoice->subscription;
                    if ($subscription && $subscription->status === 'active') {
                        $subscription->forceFill(['status' => 'grace', 'grace_until' => $invoice->due_at->addDays($graceDays)])->save();
                    }
                    $queued += $this->notifyOnce($invoice->fresh(), 'due', $invoice->due_at);
                    if ($intermediateDay > 0 && $now->greaterThanOrEqualTo($invoice->due_at->addDays($intermediateDay))) {
                        $queued += $this->notifyOnce($invoice->fresh(), 'grace', $invoice->due_at->addDays($intermediateDay));
                    }
                    $freshSubscription = $invoice->subscription?->fresh();
                    $graceUntil = $freshSubscription?->grace_until ?? $invoice->due_at->addDays($graceDays);
                    if ($now->greaterThanOrEqualTo($graceUntil) && $invoice->subscription && ! in_array($invoice->subscription->status, ['suspended', 'cancelled'], true)) {
                        $invoice->subscription->forceFill(['status' => 'suspended', 'suspended_at' => $now])->save();
                        $queued += $this->notifyOnce($invoice->fresh(), 'suspended', $graceUntil);
                        $suspended++;
                    }
                }
            }
        });

        return ['notifications_queued' => $queued, 'subscriptions_suspended' => $suspended];
    }

    private function notifyOnce(Invoice $invoice, string $type, CarbonInterface $scheduledAt): int
    {
        $created = false;
        DB::transaction(function () use ($invoice, $type, $scheduledAt, &$created): void {
            $notification = BillingNotification::firstOrCreate(
                ['invoice_id' => $invoice->id, 'type' => $type],
                ['status' => 'queued', 'attempts' => 1, 'scheduled_at' => $scheduledAt]
            );
            $created = $notification->wasRecentlyCreated;
            if ($created && $invoice->client->billingProfile?->email) {
                $invoice->client->billingProfile->notify(new BillingReminderNotification($invoice, $type));
            }
        });

        return $created ? 1 : 0;
    }

    private function setting(string $key, int $fallback): int
    {
        $value = DB::table('settings')->where('key', $key)->value('value');
        $decoded = is_string($value) ? json_decode($value, true) : null;

        return is_numeric($decoded) ? (int) $decoded : $fallback;
    }
}
