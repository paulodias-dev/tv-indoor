<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Models\User;
use App\Services\Access;
use App\Services\Audit;
use App\Services\Entitlement;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

final class UserController extends Controller
{
    public function __construct(private Access $access, private Entitlement $entitlement) {}

    public function index(Request $r)
    {
        $this->access->require($r->user(), 'users.view');
        $filters = $r->validate(['client_id' => 'sometimes|integer', 'q' => 'sometimes|string|max:150']);
        $query = $this->access->users($r->user())->with('role:id,name');
        if (isset($filters['client_id'])) {
            $query->where('client_id', $this->access->client($r->user(), $filters['client_id'])->id);
        }
        if (isset($filters['q'])) {
            $query->where(fn ($q) => $q->where('name', 'like', '%'.$filters['q'].'%')->orWhere('email', 'like', '%'.$filters['q'].'%'));
        }

        return $query->orderBy('id')->paginate(25);
    }

    public function store(Request $r)
    {
        $actor = $r->user();
        $this->access->require($actor, 'users.create');
        $this->access->require($actor, 'roles.assign');
        $data = $this->validateData($r);
        $clientId = isset($data['client_id']) ? (int) $data['client_id'] : null;
        $role = Role::findOrFail($data['role_id']);
        if ($clientId !== null) {
            $this->entitlement->assertCanAdd($this->access->client($actor, $clientId), 'users');
        }
        if (array_key_exists('access_hours', $data)) {
            $this->access->require($actor, 'access_hours.manage');
        }
        $this->access->ensureDelegation($actor, $role, $clientId, $data['access_hours'] ?? null);
        $user = DB::transaction(function () use ($data, $actor) {
            $user = User::create($data);
            Audit::record('users.create', $actor, $user->client_id, 'user', $user->id);

            return $user;
        });

        return response()->json($user->fresh()->load('role:id,name'), 201);
    }

    public function update(Request $r, int $id)
    {
        $actor = $r->user();
        $this->access->require($actor, 'users.update');
        $target = $this->access->users($actor)->findOrFail($id);
        $this->access->ensureManage($actor, $target);
        $data = $this->validateData($r, $target);
        if (isset($data['role_id'])) {
            $this->access->require($actor, 'roles.assign');
        }
        if (array_key_exists('access_hours', $data)) {
            $this->access->require($actor, 'access_hours.manage');
        }
        $role = isset($data['role_id']) ? Role::findOrFail($data['role_id']) : $target->role;
        $hours = array_key_exists('access_hours', $data) ? $data['access_hours'] : $target->access_hours;
        $this->access->ensureDelegation($actor, $role, $target->client_id, $hours);
        DB::transaction(function () use ($data, $actor, $target) {
            $locked = User::lockForUpdate()->findOrFail($target->id);
            $this->access->ensureManage($actor, $locked);
            $locked->fill($data);
            if ($locked->isDirty(['password', 'email', 'role_id', 'access_hours'])) {
                $locked->auth_version++;
            }
            $locked->save();
            Audit::record('users.update', $actor, $locked->client_id, 'user', $locked->id, ['fields' => array_keys($data)]);
        });

        return $target->fresh()->load('role:id,name');
    }

    public function status(Request $r, int $id)
    {
        $active = $r->validate(['active' => 'required|boolean'])['active'];
        $actor = $r->user();
        $this->access->require($actor, $active ? 'users.activate' : 'users.disable');
        $target = $this->access->users($actor)->findOrFail($id);
        $this->access->ensureManage($actor, $target);
        DB::transaction(function () use ($target, $active, $actor) {
            $locked = User::lockForUpdate()->findOrFail($target->id);
            $locked->forceFill(['active' => $active, 'auth_version' => $locked->auth_version + 1])->save();
            DB::table('sessions')->where('user_id', $locked->id)->delete();
            Audit::record($active ? 'users.activate' : 'users.disable', $actor, $locked->client_id, 'user', $locked->id);
        });

        return $target->fresh();
    }

    public function destroy(Request $r, int $id)
    {
        $r->validate(['confirm' => 'required|accepted']);
        $actor = $r->user();
        $this->access->require($actor, 'users.delete');
        $target = $this->access->users($actor)->findOrFail($id);
        $this->access->ensureManage($actor, $target);
        DB::transaction(function () use ($actor, $target) {
            $locked = User::lockForUpdate()->findOrFail($target->id);
            $locked->forceFill(['active' => false, 'auth_version' => $locked->auth_version + 1])->save();
            $locked->delete();
            DB::table('sessions')->where('user_id', $locked->id)->delete();
            Audit::record('users.delete', $actor, $locked->client_id, 'user', $locked->id);
        });

        return response()->noContent();
    }

    private function validateData(Request $r, ?User $target = null): array
    {
        if ($r->has('email')) {
            $r->merge(['email' => strtolower(trim((string) $r->input('email')))]);
        }
        $required = $target ? 'sometimes' : 'required';
        $unique = Rule::unique('users', 'email');
        if ($target) {
            $unique->ignore($target->id);
        }
        $data = $r->validate([
            'name' => [$required, 'string', 'max:150'], 'email' => [$required, 'email', 'max:191', $unique],
            'password' => [$required, 'string', Password::min(12)],
            'role_id' => [$required, 'integer'], 'client_id' => [$target ? 'prohibited' : 'nullable', 'integer'],
            'access_hours' => 'sometimes|nullable|array|max:28',
            'access_hours.*.day' => 'required|integer|between:1,7',
            'access_hours.*.start' => 'required|date_format:H:i',
            'access_hours.*.end' => 'required|date_format:H:i|different:access_hours.*.start',
        ]);

        return $data;
    }
}
