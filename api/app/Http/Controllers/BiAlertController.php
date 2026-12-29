<?php

namespace App\Http\Controllers;

use App\Services\Access;
use App\Services\BiAlertService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class BiAlertController extends Controller
{
    public function index(Request $request, BiAlertService $alerts)
    {
        $actor = $request->user();
        app(Access::class)->require($actor, 'alert.view');
        $filters = $request->validate([
            'status' => ['sometimes', Rule::in(['open', 'acknowledged', 'resolved'])],
            'type' => ['sometimes', 'string', 'max:50'],
            'severity' => ['sometimes', Rule::in(['info', 'warning', 'critical'])],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $alerts->sync($actor);

        return response()->json($alerts->list($actor, $filters));
    }

    public function read(Request $request, int $id, BiAlertService $alerts)
    {
        return response()->json($alerts->markRead($request->user(), $id));
    }

    public function resolve(Request $request, int $id, BiAlertService $alerts)
    {
        return response()->json($alerts->resolve($request->user(), $id));
    }
}
