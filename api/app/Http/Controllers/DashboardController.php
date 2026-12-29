<?php

namespace App\Http\Controllers;

use App\Services\Access;
use App\Services\BiDashboardService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class DashboardController extends Controller
{
    public function summary(Request $request, BiDashboardService $dashboard)
    {
        $actor = $request->user();
        app(Access::class)->require($actor, 'dashboard.view');

        return response()->json($dashboard->summary($actor, $this->filters($request)));
    }

    public function drilldown(Request $request, string $type, BiDashboardService $dashboard)
    {
        $actor = $request->user();
        app(Access::class)->require($actor, 'dashboard.view');
        abort_unless(in_array($type, ['clients', 'login_inactive', 'invoices', 'tvs', 'alerts', 'playback', 'storage'], true), 422, 'Detalhamento BI inválido.');

        return response()->json($dashboard->drilldown($actor, $type, $this->filters($request)));
    }

    private function filters(Request $request): array
    {
        $data = $request->validate([
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date'],
            'client_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'unit_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'point_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'connection_status' => ['sometimes', 'nullable', Rule::in(['online', 'delayed', 'offline', 'never_connected'])],
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);

        foreach (['client_id', 'unit_id', 'point_id', 'page'] as $key) {
            if (array_key_exists($key, $data) && $data[$key] !== null) {
                $data[$key] = (int) $data[$key];
            }
        }

        return $data;
    }
}
