<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Services\Access;
use App\Services\Audit;
use App\Services\MercadoPagoGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class InvoiceController extends Controller
{
    public function __construct(private Access $access, private MercadoPagoGateway $gateway) {}

    public function index(Request $request)
    {
        $actor = $request->user();
        $this->access->require($actor, 'invoices.view');
        $query = Invoice::with('client:id,name')->whereIn('client_id', $this->access->clients($actor)->select('clients.id'))->orderByDesc('due_at');
        if ($request->filled('status')) {
            $query->where('status', $request->validate(['status' => 'in:open,overdue,paid,cancelled,adjusted'])['status']);
        }

        return response()->json(['data' => $query->paginate(25)->through(fn (Invoice $invoice) => $this->present($invoice))]);
    }

    public function show(Request $request, int $id)
    {
        $actor = $request->user();
        $this->access->require($actor, 'invoices.view');
        $invoice = Invoice::with(['client:id,name', 'subscription', 'payments'])->findOrFail($id);
        $this->access->client($actor, $invoice->client_id);

        return response()->json($this->present($invoice, true));
    }

    public function checkout(Request $request, int $id)
    {
        $actor = $request->user();
        $invoice = $this->invoiceInScope($actor, $id, true);
        abort_if($invoice->status === 'paid', 409, 'A fatura já está paga.');
        $result = $this->gateway->createCheckout($invoice);
        $invoice->forceFill(['gateway' => 'mercadopago', 'gateway_environment' => $result['environment'], 'gateway_reference' => $result['id'], 'payment_url' => $result['url']])->save();
        Audit::record('invoices.checkout', $actor, $invoice->client_id, 'invoice', $invoice->id, ['environment' => $result['environment']]);

        return response()->json($this->present($invoice->fresh()));
    }

    public function pix(Request $request, int $id)
    {
        $actor = $request->user();
        $invoice = $this->invoiceInScope($actor, $id, true);
        abort_if($invoice->status === 'paid', 409, 'A fatura já está paga.');
        $result = $this->gateway->createPix($invoice);
        DB::transaction(function () use ($invoice, $result): void {
            $invoice->forceFill(['gateway' => 'mercadopago', 'gateway_environment' => $result['environment'], 'gateway_reference' => $result['id'], 'pix_qr_code' => $result['qr_code'], 'payment_url' => $result['ticket_url']])->save();
            $invoice->payments()->updateOrCreate(['provider' => 'mercadopago', 'environment' => $result['environment'], 'external_id' => $result['id']], ['status' => $result['status'], 'amount_cents' => $invoice->amount_cents, 'currency' => $invoice->currency]);
        });
        Audit::record('invoices.pix', $actor, $invoice->client_id, 'invoice', $invoice->id, ['environment' => $result['environment']]);

        return response()->json([...$this->present($invoice->fresh()), 'pix_qr_code' => $result['qr_code'], 'pix_ticket_url' => $result['ticket_url']]);
    }

    private function invoiceInScope($actor, int $id, bool $payment = false): Invoice
    {
        $this->access->require($actor, $payment ? ($this->access->can($actor, 'invoices.manage') ? 'invoices.manage' : 'invoices.pay') : 'invoices.view');
        $invoice = Invoice::with(['client', 'subscription'])->findOrFail($id);
        $this->access->client($actor, $invoice->client_id);

        return $invoice;
    }

    private function present(Invoice $invoice, bool $detail = false): array
    {
        $data = [...$invoice->publicData(), 'client_name' => $invoice->client?->name];
        if ($detail) {
            $data['payments'] = $invoice->payments->map(fn ($payment) => ['id' => $payment->id, 'provider' => $payment->provider, 'environment' => $payment->environment, 'external_id' => $payment->external_id, 'status' => $payment->status, 'amount_cents' => $payment->amount_cents, 'confirmed_at' => $payment->confirmed_at?->toISOString()]);
            $data['pix_qr_code'] = $invoice->pix_qr_code;
        }

        return $data;
    }
}
