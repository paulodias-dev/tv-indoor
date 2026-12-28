<?php

namespace App\Http\Controllers;

use App\Services\Access;
use App\Services\Audit;
use App\Support\TaxId;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class BillingProfileController extends Controller
{
    public function __construct(private Access $access) {}

    public function show(Request $request, int $clientId)
    {
        $this->access->require($request->user(), 'billing_profile.view');
        $client = $this->access->client($request->user(), $clientId);

        return response()->json($client->billingProfile);
    }

    public function update(Request $request, int $clientId)
    {
        $actor = $request->user();
        $this->access->require($actor, 'billing_profile.update');
        $client = $this->access->client($actor, $clientId);
        $data = $request->validate([
            'tax_id' => 'required|string|max:20', 'legal_name' => 'required|string|max:180',
            'email' => 'required|email|max:191', 'postal_code' => 'required|string|max:9',
            'street' => 'required|string|max:180', 'number' => 'required|string|max:30',
            'complement' => 'sometimes|nullable|string|max:120', 'neighborhood' => 'required|string|max:120',
            'city' => 'required|string|max:120', 'state' => ['required', 'string', 'size:2'], 'country' => 'sometimes|string|size:2',
        ]);
        $data['tax_id'] = TaxId::normalize($data['tax_id']);
        if (! TaxId::valid($data['tax_id'])) {
            throw ValidationException::withMessages(['tax_id' => ['Informe um CPF ou CNPJ válido.']]);
        }
        $data['email'] = strtolower(trim($data['email']));
        $data['postal_code'] = preg_replace('/\D+/', '', $data['postal_code']) ?? '';
        $data['state'] = strtoupper($data['state']);
        $data['country'] = strtoupper($data['country'] ?? 'BR');
        $profile = $client->billingProfile()->updateOrCreate(['client_id' => $client->id], $data);
        Audit::record('billing_profile.update', $actor, $client->id, 'billing_profile', $profile->id);

        return response()->json([...$profile->toArray(), 'complete' => $profile->isComplete()]);
    }
}
