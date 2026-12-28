<?php

namespace App\Services;

use App\Models\BillingProfile;
use App\Models\Invoice;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;

final class MercadoPagoGateway
{
    public function mode(): string
    {
        $value = DB::table('settings')->where('key', 'mercadopago.mode')->value('value');
        $mode = is_string($value) ? json_decode($value, true) : null;

        return in_array($mode, ['sandbox', 'production'], true) ? $mode : 'sandbox';
    }

    public function configured(?string $mode = null): bool
    {
        return filled($this->secret('mercadopago.'.($mode ?? $this->mode()).'.access_token'));
    }

    public function createCheckout(Invoice $invoice): array
    {
        $mode = $this->mode();
        $profile = $invoice->client->billingProfile;
        $response = $this->client($mode)->post('/checkout/preferences', [
            'items' => [[
                'id' => 'invoice-'.$invoice->id,
                'title' => 'TV Indoor — fatura '.$invoice->number,
                'quantity' => 1,
                'currency_id' => $invoice->currency,
                'unit_price' => $this->amount($invoice->amount_cents),
            ]],
            'payer' => ['email' => $profile?->email],
            'external_reference' => 'invoice:'.$invoice->id,
            'metadata' => ['invoice_id' => $invoice->id, 'client_id' => $invoice->client_id],
            'notification_url' => config('indoor.mercadopago_webhook_url'),
            'back_urls' => [
                'success' => config('indoor.frontend_url').'/financeiro/faturas/'.$invoice->id,
                'failure' => config('indoor.frontend_url').'/financeiro/faturas/'.$invoice->id,
                'pending' => config('indoor.frontend_url').'/financeiro/faturas/'.$invoice->id,
            ],
        ]);
        $this->ensureSuccess($response);
        $data = $response->json();
        abort_unless(filled($data['init_point'] ?? null), 502, 'O Mercado Pago não retornou o link de checkout.');

        return ['id' => $data['id'] ?? null, 'url' => $data['init_point'], 'environment' => $mode];
    }

    public function createPix(Invoice $invoice): array
    {
        $mode = $this->mode();
        $profile = $invoice->client->billingProfile;
        abort_unless($profile instanceof BillingProfile, 422, 'Perfil de faturamento incompleto.');
        $name = preg_split('/\s+/', trim($profile->legal_name), 2) ?: [$profile->legal_name];
        $response = $this->client($mode)->withHeaders(['X-Idempotency-Key' => 'invoice-'.$invoice->id.'-pix'])->post('/v1/payments', [
            'transaction_amount' => $this->amount($invoice->amount_cents),
            'description' => 'TV Indoor — fatura '.$invoice->number,
            'payment_method_id' => 'pix',
            'external_reference' => 'invoice:'.$invoice->id,
            'notification_url' => config('indoor.mercadopago_webhook_url'),
            'payer' => [
                'email' => $profile->email,
                'first_name' => $name[0] ?? $profile->legal_name,
                'last_name' => $name[1] ?? $name[0] ?? $profile->legal_name,
                'identification' => ['type' => strlen($profile->tax_id) === 11 ? 'CPF' : 'CNPJ', 'number' => $profile->tax_id],
            ],
        ]);
        $this->ensureSuccess($response);
        $data = $response->json();
        $qr = data_get($data, 'point_of_interaction.transaction_data.qr_code');
        abort_unless(filled($qr), 502, 'O Mercado Pago não retornou o código Pix.');

        return [
            'id' => (string) ($data['id'] ?? ''), 'status' => $data['status'] ?? 'pending',
            'qr_code' => $qr, 'ticket_url' => data_get($data, 'point_of_interaction.transaction_data.ticket_url'),
            'environment' => $mode,
        ];
    }

    public function payment(string $id, ?string $mode = null): array
    {
        $response = $this->client($mode ?? $this->mode())->get('/v1/payments/'.rawurlencode($id));
        $this->ensureSuccess($response);

        return $response->json();
    }

    public function testConnection(?string $mode = null): array
    {
        $selected = $mode ?? $this->mode();
        abort_unless($this->configured($selected), 422, 'Configure o access token do ambiente antes de testar a conexão.');
        $started = microtime(true);
        $response = $this->client($selected)->get('/v1/payment_methods');
        $this->ensureSuccess($response);

        return ['environment' => $selected, 'ok' => true, 'latency_ms' => (int) round((microtime(true) - $started) * 1000)];
    }

    public function webhookSecret(?string $mode = null): ?string
    {
        return $this->secret('mercadopago.'.($mode ?? $this->mode()).'.webhook_secret');
    }

    private function client(string $mode): PendingRequest
    {
        $token = $this->secret('mercadopago.'.$mode.'.access_token');
        abort_unless(filled($token), 422, 'Credencial do Mercado Pago não configurada para o ambiente selecionado.');

        return Http::baseUrl((string) config('indoor.mercadopago_api_url'))
            ->acceptJson()->asJson()->withToken($token)->timeout(20)->retry(2, 250, throw: false);
    }

    private function secret(string $key): ?string
    {
        $value = DB::table('settings')->where('key', $key)->where('secret', true)->value('value');
        if (! $value) {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (\Throwable) {
            return null;
        }
    }

    private function amount(int $cents): float
    {
        return (float) number_format($cents / 100, 2, '.', '');
    }

    private function ensureSuccess($response): void
    {
        if (! $response->successful()) {
            throw new RuntimeException('Mercado Pago respondeu com erro '.$response->status().'.');
        }
    }
}
