<?php

namespace App\Http\Controllers;

use App\Models\Point;
use App\Models\Unit;
use App\Services\Access;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class PointController extends Controller
{
    public function __construct(private Access $access) {}

    public function index(Request $request, int $clientId)
    {
        $this->access->require($request->user(), 'points.view');
        $client = $this->access->client($request->user(), $clientId);
        $query = $client->points()->with('unit:id,name')->withCount('tvDevices')->orderBy('name');
        if ($request->filled('unit_id')) {
            $query->where('unit_id', (int) $request->validate(['unit_id' => 'integer'])['unit_id']);
        }

        return $query->paginate(25);
    }

    public function store(Request $request, int $clientId)
    {
        $actor = $request->user();
        $this->access->require($actor, 'points.create');
        $client = $this->access->client($actor, $clientId);
        $data = $this->data($request, false);
        $unit = Unit::whereKey($data['unit_id'])->where('client_id', $client->id)->firstOrFail();
        abort_if(! $unit->active, 422, 'A unidade está inativa.');
        $point = DB::transaction(function () use ($actor, $client, $data): Point {
            $point = $client->points()->create($data);
            Audit::record('points.create', $actor, $client->id, 'point', $point->id);

            return $point;
        });

        return response()->json($point->load('unit:id,name'), 201);
    }

    public function update(Request $request, int $id)
    {
        $actor = $request->user();
        $this->access->require($actor, 'points.update');
        $point = Point::findOrFail($id);
        $client = $this->access->client($actor, $point->client_id);
        $data = $this->data($request, true);
        if (isset($data['unit_id'])) {
            Unit::whereKey($data['unit_id'])->where('client_id', $client->id)->firstOrFail();
        }
        $point->update($data);
        Audit::record('points.update', $actor, $client->id, 'point', $point->id, ['fields' => array_keys($data)]);

        return response()->json($point->fresh()->load('unit:id,name'));
    }

    public function status(Request $request, int $id)
    {
        $actor = $request->user();
        $data = $request->validate(['active' => 'required|boolean']);
        $this->access->require($actor, $data['active'] ? 'points.activate' : 'points.disable');
        $point = Point::findOrFail($id);
        $this->access->client($actor, $point->client_id);
        $point->update(['active' => $data['active']]);
        Audit::record($data['active'] ? 'points.activate' : 'points.disable', $actor, $point->client_id, 'point', $point->id);

        return response()->json($point->fresh());
    }

    public function destroy(Request $request, int $id)
    {
        $actor = $request->user();
        $request->validate(['confirm' => 'required|accepted']);
        $this->access->require($actor, 'points.delete');
        $point = Point::findOrFail($id);
        $this->access->client($actor, $point->client_id);
        abort_if($point->tvDevices()->exists(), 409, 'Resolva as TVs deste ponto antes de removê-lo.');
        $point->delete();
        Audit::record('points.delete', $actor, $point->client_id, 'point', $point->id);

        return response()->noContent();
    }

    private function data(Request $request, bool $update): array
    {
        return $request->validate([
            'unit_id' => [$update ? 'sometimes' : 'required', 'integer'],
            'name' => [$update ? 'sometimes' : 'required', 'string', 'max:120'],
            'kind' => 'sometimes|nullable|string|max:80',
            'orientation' => 'sometimes|in:horizontal,vertical',
        ]);
    }
}
