<?php

namespace App\Http\Controllers;

use App\Models\TvDevice;
use App\Services\Access;
use App\Services\TvPairingService;
use App\Services\TvRuntimeService;
use Illuminate\Http\Request;

final class TvMonitoringController extends Controller
{
    public function __construct(private Access $access, private TvRuntimeService $runtime, private TvPairingService $pairings) {}

    public function index(Request $request)
    {
        $actor = $request->user();
        $this->access->require($actor, 'tv.monitor');
        $filters = $request->validate([
            'page' => 'sometimes|integer|min:1', 'client_id' => 'sometimes|nullable|integer',
            'status' => 'sometimes|nullable|in:inventory,active,disabled', 'connection_status' => 'sometimes|nullable|in:online,delayed,offline,never_connected',
            'q' => 'sometimes|nullable|string|max:120',
        ]);

        return response()->json($this->runtime->monitor($actor, $filters));
    }

    public function show(Request $request, int $id)
    {
        $actor = $request->user();
        $this->access->require($actor, 'tv.monitor');
        $device = TvDevice::findOrFail($id);
        $this->access->client($actor, $device->client_id);

        return response()->json($this->runtime->show($actor, $device));
    }

    public function command(Request $request, int $id)
    {
        $actor = $request->user();
        $data = $request->validate([
            'command_type' => 'required|in:play,pause,sync', 'idempotency_key' => 'sometimes|nullable|string|max:120',
        ]);
        $device = TvDevice::findOrFail($id);

        return response()->json($this->runtime->queueCommand($actor, $device, $data['command_type'], $data));
    }

    public function revoke(Request $request, int $id)
    {
        $actor = $request->user();
        $this->access->require($actor, 'tv.revoke');
        $request->validate(['confirm' => 'required|accepted']);
        $device = TvDevice::findOrFail($id);

        return response()->json($this->pairings->revoke($actor, $device));
    }
}
