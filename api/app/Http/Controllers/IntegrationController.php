<?php

namespace App\Http\Controllers;

use App\Services\Access;
use App\Services\Audit;
use App\Services\MercadoPagoGateway;
use Illuminate\Http\Request;

final class IntegrationController extends Controller
{
    public function __construct(private Access $access, private MercadoPagoGateway $gateway) {}

    public function testMercadoPago(Request $request)
    {
        $actor = $request->user();
        $this->access->require($actor, 'integrations.configure');
        $data = $request->validate(['mode' => 'sometimes|in:sandbox,production']);
        $result = $this->gateway->testConnection($data['mode'] ?? null);
        Audit::record('integrations.mercadopago.test', $actor, details: ['environment' => $result['environment'], 'ok' => true]);

        return response()->json($result);
    }
}
