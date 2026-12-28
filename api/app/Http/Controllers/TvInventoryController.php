<?php

namespace App\Http\Controllers;

use App\Models\Point;
use App\Models\TvDevice;
use App\Services\Access;
use App\Services\Audit;
use App\Services\Entitlement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class TvInventoryController extends Controller
{
    public function __construct(private Access $access, private Entitlement $entitlement) {}

    public function index(Request $request, int $clientId)
    {
        $this->access->require($request->user(), 'tv.view');
        $client = $this->access->client($request->user(), $clientId);
        $query = $client->tvDevices()->with('point:id,name,unit_id')->with('point.unit:id,name')->orderBy('name');
        if ($request->filled('status')) {
            $query->where('status', $request->validate(['status' => 'in:inventory,active,disabled'])['status']);
        }

        return $query->paginate(25);
    }

    public function store(Request $request, int $clientId)
    {
        $actor = $request->user();
        $this->access->require($actor, 'tv.create');
        $client = $this->access->client($actor, $clientId);
        $data = $request->validate(['point_id' => 'required|integer', 'name' => 'required|string|max:120', 'orientation' => 'sometimes|in:horizontal,vertical', 'notes' => 'sometimes|nullable|string|max:2000']);
        $point = Point::whereKey($data['point_id'])->where('client_id', $client->id)->firstOrFail();
        abort_if(! $point->active, 422, 'O ponto está inativo.');
        $this->entitlement->assertCanAdd($client, 'tvs');
        $data['orientation'] ??= $point->orientation;
        $tv = DB::transaction(function () use ($actor, $client, $data): TvDevice {
            $tv = $client->tvDevices()->create([...$data, 'status' => 'inventory', 'active' => true]);
            Audit::record('tv.create', $actor, $client->id, 'tv_device', $tv->id);

            return $tv;
        });

        return response()->json($tv->load('point:id,name,unit_id'), 201);
    }

    public function update(Request $request, int $id)
    {
        $actor = $request->user();
        $this->access->require($actor, 'tv.update');
        $tv = TvDevice::findOrFail($id);
        $client = $this->access->client($actor, $tv->client_id);
        $data = $request->validate(['point_id' => 'sometimes|integer', 'name' => 'sometimes|string|max:120', 'orientation' => 'sometimes|in:horizontal,vertical', 'notes' => 'sometimes|nullable|string|max:2000']);
        if (isset($data['point_id'])) {
            Point::whereKey($data['point_id'])->where('client_id', $client->id)->firstOrFail();
        }
        $tv->update($data);
        Audit::record('tv.update', $actor, $client->id, 'tv_device', $tv->id, ['fields' => array_keys($data)]);

        return response()->json($tv->fresh()->load('point:id,name,unit_id'));
    }

    public function status(Request $request, int $id)
    {
        $actor = $request->user();
        $data = $request->validate(['status' => 'required|in:inventory,active,disabled']);
        $this->access->require($actor, $data['status'] === 'disabled' ? 'tv.disable' : 'tv.activate');
        $tv = TvDevice::findOrFail($id);
        $this->access->client($actor, $tv->client_id);
        $tv->forceFill(['status' => $data['status'], 'active' => $data['status'] !== 'disabled'])->save();
        Audit::record('tv.status', $actor, $tv->client_id, 'tv_device', $tv->id, ['status' => $data['status']]);

        return response()->json($tv->fresh());
    }

    public function destroy(Request $request, int $id)
    {
        $actor = $request->user();
        $request->validate(['confirm' => 'required|accepted']);
        $this->access->require($actor, 'tv.delete');
        $tv = TvDevice::findOrFail($id);
        $this->access->client($actor, $tv->client_id);
        $tv->delete();
        Audit::record('tv.delete', $actor, $tv->client_id, 'tv_device', $tv->id);

        return response()->noContent();
    }
}
