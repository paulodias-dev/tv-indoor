<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Support\AccessHours;
use App\Support\Permissions;
use Illuminate\Database\Eloquent\Builder;

final class Access
{
    public function eligible(User $user): bool
    {
        return $user->active && ! $user->trashed()
            && ($user->client_id === null || $user->client?->active)
            && ($user->is_super_admin || AccessHours::allows($user->access_hours, now(config('indoor.access_timezone'))));
    }

    public function permissions(User $user): array
    {
        if ($user->is_super_admin && $user->client_id === null) {
            return Permissions::all();
        }
        $role = $user->role;
        if (! $role || $role->protected || $role->scope !== ($user->client_id ? 'client' : 'matrix')
            || ($role->client_id !== null && $role->client_id !== $user->client_id)) {
            return [];
        }

        return array_values(array_intersect($role->permissions, $user->client_id ? Permissions::SHARED : Permissions::all()));
    }

    public function can(User $user, string $action): bool
    {
        return $this->eligible($user) && in_array($action, $this->permissions($user), true);
    }

    public function require(User $user, string $action): void
    {
        abort_unless($this->can($user, $action), 403, 'Ação não autorizada.');
    }

    public function clients(User $user): Builder
    {
        $query = Client::query();
        if ($user->is_super_admin) {
            return $query;
        }
        if ($user->client_id !== null) {
            return $query->whereKey($user->client_id);
        }

        return $query->where(function ($q) use ($user) {
            $q->whereDoesntHave('assignedUsers')->orWhereHas('assignedUsers', fn ($assigned) => $assigned->where('users.id', $user->id));
        });
    }

    public function client(User $actor, int $id): Client
    {
        return $this->clients($actor)->findOrFail($id);
    }

    public function users(User $actor): Builder
    {
        $query = User::query();
        if ($actor->is_super_admin) {
            return $query;
        }

        return $query->whereNotNull('client_id')->whereIn('client_id', $this->clients($actor)->select('clients.id'));
    }

    public function ensureDelegation(User $actor, Role $role, ?int $clientId, ?array $hours): void
    {
        abort_if($role->protected || $role->scope !== ($clientId === null ? 'matrix' : 'client')
            || ($role->client_id !== null && $role->client_id !== $clientId), 403);
        if ($clientId !== null) {
            $this->client($actor, $clientId);
        }
        if ($actor->is_super_admin) {
            return;
        }
        abort_if($clientId === null || array_diff($role->permissions, $this->permissions($actor))
            || ! AccessHours::contains($actor->access_hours, $hours), 403, 'Delegação excede sua autoridade.');
    }

    public function ensureManage(User $actor, User $target): void
    {
        abort_if($actor->id === $target->id || $target->is_super_admin, 403, 'Conta protegida; use o perfil para editar sua conta.');
        $this->ensureDelegation($actor, $target->role, $target->client_id, $target->access_hours);
    }
}
