<?php

namespace App\Http\Controllers;

use App\Services\Access;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

final class AuditController extends Controller
{
    public function index(Request $r)
    {
        $actor = $r->user();
        $access = app(Access::class);
        $access->require($actor, 'audit.view');
        $query = DB::table('audit_logs')->orderByDesc('id');
        if (! $actor->is_super_admin) {
            $query->whereIn('client_id', $access->clients($actor)->select('clients.id'));
        }

        return $query->paginate(50);
    }
}
