<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\User;
use App\Services\Access;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class ScopeController extends Controller
{
    public function __construct(private Access $access) {}

    public function index(Request $r)
    {
        $actor = $r->user();
        abort_unless($this->access->can($actor, 'clients.view') || $this->access->can($actor, 'users.view'), 403);
        $filters = $r->validate(['q' => 'sometimes|nullable|string|max:150']);
        $query = $this->access->clients($actor);
        if (! empty($filters['q'])) {
            $query->where('name', 'like', '%'.$filters['q'].'%');
        }

        return $query->select(['id', 'name', 'active'])->orderBy('name')->orderBy('id')->paginate(50);
    }

    public function operators(Request $r)
    {
        $this->access->require($r->user(), 'clients.assign');
        abort_unless($r->user()->is_super_admin, 403);

        return User::whereNull('client_id')->where('is_super_admin', false)->withTrashed()->orderBy('name')->get(['id', 'name', 'email', 'active', 'deleted_at']);
    }

    public function assignments(Request $r, int $id)
    {
        $actor = $r->user();
        $this->access->require($actor, 'clients.assign');
        abort_unless($actor->is_super_admin, 403);
        $client = $this->access->client($actor, $id);

        return response()->json(['user_ids' => $client->assignedUsers()->pluck('users.id')]);
    }

    public function assign(Request $r, int $id)
    {
        $actor = $r->user();
        $this->access->require($actor, 'clients.assign');
        // Abrir cliente para todos ou transferir carteira altera o escopo de terceiros.
        abort_unless($actor->is_super_admin, 403);
        $ids = $r->validate(['user_ids' => 'present|array', 'user_ids.*' => 'integer|distinct'])['user_ids'];
        DB::transaction(function () use ($actor, $id, $ids) {
            $client = Client::lockForUpdate()->findOrFail($id);
            $existing = $client->assignedUsers()->pluck('users.id')->all();
            $new = array_diff($ids, $existing);
            abort_unless(User::whereIn('id', $new)->whereNull('client_id')->where('is_super_admin', false)->where('active', true)->count() === count($new), 422);
            $client->assignedUsers()->sync($ids);
            Audit::record('clients.assign', $actor, $id, 'client', $id, ['user_ids' => $ids]);
        });

        return response()->json(['user_ids' => $ids]);
    }
}
