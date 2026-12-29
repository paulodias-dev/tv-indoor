<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Services\Access;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ClientController extends Controller
{
    public function __construct(private Access $access) {}

    public function index(Request $request)
    {
        $actor = $request->user();
        $this->access->require($actor, 'clients.view');
        $filters = $request->validate(['q' => 'sometimes|nullable|string|max:150', 'status' => 'sometimes|nullable|in:prospect,active,inactive,archived']);
        $query = $this->access->clients($actor)->withCount(['units', 'points', 'tvDevices']);
        if (filled($filters['q'] ?? null)) {
            $term = trim($filters['q']);
            $query->where(fn ($q) => $q->where('name', 'like', '%'.$term.'%')->orWhere('responsible_name', 'like', '%'.$term.'%')->orWhere('email', 'like', '%'.$term.'%'));
        }
        if (filled($filters['status'] ?? null)) {
            $query->where('status', $filters['status']);
        }

        return $query->orderBy('name')->paginate(25);
    }

    public function store(Request $request)
    {
        $actor = $request->user();
        $this->access->require($actor, 'clients.create');
        $data = $this->data($request, false);
        $data['active'] = $data['status'] !== 'inactive' && $data['status'] !== 'archived';
        $client = DB::transaction(function () use ($actor, $data): Client {
            $client = Client::create($data);
            Audit::record('clients.create', $actor, $client->id, 'client', $client->id);

            return $client;
        });

        return response()->json($this->present($client), 201);
    }

    public function show(Request $request, int $id)
    {
        $this->access->require($request->user(), 'clients.view');

        return response()->json($this->present($this->access->client($request->user(), $id)));
    }

    public function update(Request $request, int $id)
    {
        $actor = $request->user();
        $this->access->require($actor, 'clients.update');
        $client = $this->access->client($actor, $id);
        $data = $this->data($request, true);
        $client->fill($data)->save();
        Audit::record('clients.update', $actor, $client->id, 'client', $client->id, ['fields' => array_keys($data)]);

        return response()->json($this->present($client->fresh()));
    }

    public function status(Request $request, int $id)
    {
        $actor = $request->user();
        $data = $request->validate(['status' => 'required|in:prospect,active,inactive,archived']);
        $this->access->require($actor, in_array($data['status'], ['active', 'prospect'], true) ? 'clients.activate' : 'clients.disable');
        $client = $this->access->client($actor, $id);
        $client->forceFill(['status' => $data['status'], 'active' => ! in_array($data['status'], ['inactive', 'archived'], true)])->save();
        Audit::record('clients.status', $actor, $client->id, 'client', $client->id, ['status' => $data['status']]);

        return response()->json($this->present($client->fresh()));
    }

    public function destroy(Request $request, int $id)
    {
        $actor = $request->user();
        $request->validate(['confirm' => 'required|accepted']);
        $this->access->require($actor, 'clients.delete');
        $client = $this->access->client($actor, $id);
        DB::transaction(function () use ($actor, $client): void {
            $client->forceFill(['active' => false, 'status' => 'archived'])->save();
            $client->delete();
            Audit::record('clients.delete', $actor, $client->id, 'client', $client->id);
        });

        return response()->noContent();
    }

    private function data(Request $request, bool $update): array
    {
        $data = $request->validate([
            'name' => [$update ? 'sometimes' : 'required', 'string', 'max:150'],
            'responsible_name' => 'sometimes|nullable|string|max:150',
            'phone' => 'sometimes|nullable|string|max:30',
            'email' => 'sometimes|nullable|email|max:191',
            'status' => [$update ? 'prohibited' : 'sometimes|in:prospect,active,inactive,archived'],
        ]);
        if (array_key_exists('email', $data) && $data['email'] !== null) {
            $data['email'] = strtolower(trim($data['email']));
        }
        if (! $update) {
            $data['status'] ??= 'prospect';
        }

        return $data;
    }

    private function present(Client $client): array
    {
        $client->loadMissing('billingProfile');

        return [
            'id' => $client->id, 'name' => $client->name, 'responsible_name' => $client->responsible_name,
            'phone' => $client->phone, 'email' => $client->email, 'active' => $client->active, 'status' => $client->status,
            'billing_profile_complete' => $client->billingProfile?->isComplete() ?? false,
            'units_count' => $client->units_count ?? $client->units()->count(),
            'points_count' => $client->points_count ?? $client->points()->count(),
            'tv_devices_count' => $client->tv_devices_count ?? $client->tvDevices()->count(),
            'created_at' => $client->created_at?->toISOString(), 'updated_at' => $client->updated_at?->toISOString(),
        ];
    }
}
