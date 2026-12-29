<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\PaymentEvent;
use App\Services\MercadoPagoGateway;
use App\Services\PaymentReconciliation;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class MercadoPagoWebhookController extends Controller
{
    public function __construct(private MercadoPagoGateway $gateway, private PaymentReconciliation $reconciliation) {}

    public function __invoke(Request $request)
    {
        $mode = $this->gateway->mode();
        $this->validateSignature($request, $this->gateway->webhookSecret($mode));
        $payload = $request->json()->all();
        $dataId = (string) ($request->query('data.id') ?? data_get($payload, 'data.id', ''));
        $eventId = (string) ($payload['id'] ?? ($payload['type'] ?? 'event').':'.$dataId);
        $event = PaymentEvent::firstOrCreate(
            ['provider' => 'mercadopago', 'environment' => $mode, 'event_id' => $eventId],
            ['event_type' => $payload['type'] ?? $payload['action'] ?? null, 'status' => 'received', 'payload' => $this->redact($payload)]
        );
        if (! $event->wasRecentlyCreated && $event->status === 'processed') {
            return response()->json(['received' => true, 'duplicate' => true]);
        }
        if (($payload['type'] ?? null) !== 'payment' && ! str_starts_with((string) ($payload['action'] ?? ''), 'payment.')) {
            $event->forceFill(['status' => 'ignored', 'processed_at' => now()])->save();

            return response()->json(['received' => true, 'ignored' => true]);
        }
        abort_unless($dataId !== '', 422, 'Evento sem identificador de pagamento.');
        $payment = $this->gateway->payment($dataId, $mode);
        $reference = (string) ($payment['external_reference'] ?? '');
        $invoiceId = str_starts_with($reference, 'invoice:') ? (int) Str::after($reference, 'invoice:') : null;
        $invoice = $invoiceId ? Invoice::find($invoiceId) : null;
        if (! $invoice) {
            $event->forceFill(['status' => 'error', 'error' => 'Fatura não encontrada pela referência externa.', 'processed_at' => now()])->save();

            return response()->json(['received' => true], 202);
        }
        $this->reconciliation->apply($invoice, $payment, $mode, (string) $dataId);
        $event->forceFill(['status' => 'processed', 'processed_at' => now()])->save();

        return response()->json(['received' => true]);
    }

    private function validateSignature(Request $request, ?string $secret): void
    {
        abort_unless(filled($secret), 401, 'Webhook não configurado.');
        $signature = (string) $request->header('x-signature');
        $requestId = (string) $request->header('x-request-id');
        $dataId = (string) ($request->query('data.id') ?? data_get($request->json()->all(), 'data.id', ''));
        preg_match('/(?:^|,)ts=([^,]+)/', $signature, $tsMatch);
        preg_match('/(?:^|,)v1=([^,]+)/', $signature, $hashMatch);
        $timestamp = $tsMatch[1] ?? null;
        $provided = $hashMatch[1] ?? null;
        abort_unless($timestamp && $provided && $dataId, 401, 'Assinatura de webhook inválida.');
        $manifest = 'id:'.$dataId.';request-id:'.$requestId.';ts:'.$timestamp.';';
        $expected = hash_hmac('sha256', $manifest, $secret);
        abort_unless(hash_equals($expected, $provided), 401, 'Assinatura de webhook inválida.');
    }

    private function redact(array $payload): array
    {
        foreach (['payer', 'card', 'identification', 'token', 'access_token'] as $key) {
            if (array_key_exists($key, $payload)) {
                $payload[$key] = '[redacted]';
            }
        }

        return $payload;
    }
}
