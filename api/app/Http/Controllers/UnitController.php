<?php

namespace App\Http\Controllers;

use App\Models\Unit;
use App\Services\Access;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class UnitController extends Controller
{
    public function __construct(private Access $access) {}

    public function index(Request $request, int $clientId)
    {
        $this->access->require($request->user(), 'units.view');
        $client = $this->access->client($request->user(), $clientId);

        return $client->units()->withCount('points')->orderBy('name')->paginate(25);
    }

    public function store(Request $request, int $clientId)
    {
        $actor = $request->user();
        $this->access->require($actor, 'units.create');
        $client = $this->access->client($actor, $clientId);
        $data = $request->validate(['name' => 'required|string|max:120', 'code' => 'sometimes|nullable|string|max:50', 'address' => 'sometimes|nullable|string|max:220']);
        $this->ensureCode($clientId, $data['code'] ?? null);
        $unit = DB::transaction(function () use ($actor, $client, $data): Unit {
            $unit = $client->units()->create([...$data, 'active' => true]);
            Audit::record('units.create', $actor, $client->id, 'unit', $unit->id);

            return $unit;
        });

        return response()->json($unit, 201);
    }

    public function update(Request $request, int $id)
    {
        $actor = $request->user();
        $this->access->require($actor, 'units.update');
        $unit = Unit::findOrFail($id);
        $this->access->client($actor, $unit->client_id);
        $data = $request->validate(['name' => 'sometimes|required|string|max:120', 'code' => 'sometimes|nullable|string|max:50', 'address' => 'sometimes|nullable|string|max:220']);
        if (array_key_exists('code', $data)) {
            $this->ensureCode($unit->client_id, $data['code'], $unit->id);
        }
        $unit->update($data);
        Audit::record('units.update', $actor, $unit->client_id, 'unit', $unit->id, ['fields' => array_keys($data)]);

        return response()->json($unit->fresh());
    }

    public function status(Request $request, int $id)
    {
        $actor = $request->user();
        $data = $request->validate(['active' => 'required|boolean']);
        $this->access->require($actor, $data['active'] ? 'units.activate' : 'units.disable');
        $unit = Unit::findOrFail($id);
        $this->access->client($actor, $unit->client_id);
        $unit->update(['active' => $data['active']]);
        Audit::record($data['active'] ? 'units.activate' : 'units.disable', $actor, $unit->client_id, 'unit', $unit->id);

        return response()->json($unit->fresh());
    }

    public function destroy(Request $request, int $id)
    {
        $actor = $request->user();
        $request->validate(['confirm' => 'required|accepted']);
        $this->access->require($actor, 'units.delete');
        $unit = Unit::findOrFail($id);
        $this->access->client($actor, $unit->client_id);
        abort_if($unit->points()->exists(), 409, 'Resolva os pontos desta unidade antes de removê-la.');
        $unit->delete();
        Audit::record('units.delete', $actor, $unit->client_id, 'unit', $unit->id);

        return response()->noContent();
    }

    private function ensureCode(int $clientId, ?string $code, ?int $ignore = null): void
    {
        if (blank($code)) {
            return;
        }
        $query = Unit::where('client_id', $clientId)->where('code', $code);
        if ($ignore) {
            $query->where('id', '<>', $ignore);
        }
        abort_if($query->exists(), 422, 'O código da unidade já está em uso neste cliente.');
    }
}
