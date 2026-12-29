<?php

namespace App\Services;

use App\Models\Invoice;
use App\Models\Payment;
use Illuminate\Support\Facades\DB;

final class PaymentReconciliation
{
    public function apply(Invoice $invoice, array $payload, string $environment, string $externalId): Payment
    {
        return DB::transaction(function () use ($invoice, $payload, $environment, $externalId): Payment {
            $locked = Invoice::with('subscription')->lockForUpdate()->findOrFail($invoice->id);
            $status = (string) ($payload['status'] ?? 'pending');
            $amountCents = $this->amountCents($payload['transaction_amount'] ?? null);
            $currency = filled(data_get($payload, 'currency_id')) ? strtoupper(trim((string) data_get($payload, 'currency_id'))) : null;
            $matches = $amountCents !== null
                && $currency !== null
                && $amountCents === $locked->amount_cents
                && $currency === strtoupper((string) $locked->currency);
            $paymentStatus = $matches ? $status : 'amount_mismatch';
            $payment = Payment::updateOrCreate(
                ['provider' => 'mercadopago', 'environment' => $environment, 'external_id' => $externalId],
                ['invoice_id' => $locked->id, 'status' => $paymentStatus, 'amount_cents' => $amountCents, 'currency' => $currency, 'confirmed_at' => $status === 'approved' && $matches ? now() : null, 'payload' => $this->redact($payload)]
            );
            if ($status === 'approved' && $matches) {
                $locked->forceFill(['status' => 'paid', 'paid_at' => $locked->paid_at ?? now(), 'gateway' => 'mercadopago', 'gateway_environment' => $environment, 'gateway_reference' => $externalId])->save();
                $subscription = $locked->subscription;
                if ($subscription && $subscription->status !== 'cancelled') {
                    $subscription->forceFill(['status' => 'active', 'grace_until' => null, 'suspended_at' => null, 'starts_at' => $subscription->starts_at ?? now()])->save();
                    $subscription->client->forceFill(['active' => true, 'status' => 'active'])->save();
                }
                Audit::record('payments.confirmed', null, $locked->client_id, 'invoice', $locked->id, ['provider' => 'mercadopago', 'payment_id' => $externalId]);
            }

            return $payment;
        });
    }

    private function redact(array $payload): array
    {
        foreach (['card', 'payer', 'identification', 'token', 'access_token'] as $key) {
            if (array_key_exists($key, $payload)) {
                $payload[$key] = '[redacted]';
            }
        }

        return $payload;
    }

    private function amountCents(mixed $value): ?int
    {
        if (is_float($value)) {
            if (! is_finite($value)) {
                return null;
            }
            $value = number_format($value, 2, '.', '');
        } elseif (is_int($value)) {
            $value = $value.'.00';
        } elseif (! is_string($value)) {
            return null;
        }

        $value = trim($value);
        if (! preg_match('/^(?:0|[1-9][0-9]{0,9})(?:\.[0-9]{1,2})?$/D', $value)) {
            return null;
        }

        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');

        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }
}
