<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Services\Access;
use App\Services\Audit;
use App\Support\AccessHours;
use App\Support\Permissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

final class RoleController extends Controller
{
    public function __construct(private Access $access) {}

    public function index(Request $r)
    {
        $actor = $r->user();
        $this->access->require($actor, 'roles.view');
        $q = Role::query()->where('protected', false);
        if (! $actor->is_super_admin) {
            $q->where('scope', 'client')->where(fn ($b) => $b->whereNull('client_id')->orWhereIn('client_id', $this->access->clients($actor)->select('clients.id')));
        }

        return response()->json(['data' => $q->orderBy('name')->get(), 'available_permissions' => $this->access->permissions($actor)]);
    }

    public function store(Request $r)
    {
        $actor = $r->user();
        $this->access->require($actor, 'roles.create');
        $data = $r->validate(['name' => 'required|string|max:100', 'scope' => 'required|in:matrix,client', 'client_id' => 'nullable|integer',
            'permissions' => 'present|array', 'permissions.*' => ['distinct', Rule::in(Permissions::all())]]);
        $data['client_id'] = isset($data['client_id']) ? (int) $data['client_id'] : null;
        $this->guardRole($actor, $data['scope'], $data['client_id'], $data['permissions']);
        $role = DB::transaction(function () use ($actor, $data) {
            $role = Role::create([...$data, 'code' => 'custom-'.Str::uuid()]);
            Audit::record('roles.create', $actor, $role->client_id, 'role', $role->id);

            return $role;
        });

        return response()->json($role, 201);
    }

    public function update(Request $r, int $id)
    {
        $actor = $r->user();
        $this->access->require($actor, 'roles.update');
        $role = Role::where('protected', false)->findOrFail($id);
        $data = $r->validate(['name' => 'required|string|max:100', 'permissions' => 'present|array', 'permissions.*' => ['distinct', Rule::in(Permissions::all())]]);
        $this->guardRole($actor, $role->scope, $role->client_id, $role->permissions);
        $this->guardRole($actor, $role->scope, $role->client_id, $data['permissions']);
        DB::transaction(function () use ($actor, $role, $data) {
            $locked = Role::lockForUpdate()->findOrFail($role->id);
            abort_if(! $actor->is_super_admin && $actor->role_id === $locked->id, 403);
            if (! $actor->is_super_admin) {
                foreach (User::where('role_id', $locked->id)->get() as $u) {
                    abort_unless($u->client_id === $locked->client_id && AccessHours::contains($actor->access_hours, $u->access_hours), 403);
                }
            }
            $locked->update($data);
            Audit::record('roles.update', $actor, $locked->client_id, 'role', $locked->id, ['permissions' => $data['permissions']]);
        });

        return $role->fresh();
    }

    private function guardRole(User $actor, string $scope, ?int $clientId, array $permissions): void
    {
        abort_if(($scope === 'matrix' && $clientId !== null) || ($scope === 'client' && array_diff($permissions, Permissions::SHARED)), 403);
        if ($clientId !== null) {
            $this->access->client($actor, $clientId);
        }
        if ($actor->is_super_admin) {
            return;
        }
        abort_if($scope !== 'client' || $clientId === null || array_diff($permissions, $this->access->permissions($actor)), 403);
    }
}
