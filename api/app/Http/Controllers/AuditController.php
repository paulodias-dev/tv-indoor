<?php

namespace App\Http\Controllers;

use App\Services\Access;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class AuditController extends Controller
{
    public function index(Request $r)
    {
        $actor = $r->user();
        $access = app(Access::class);
        $access->require($actor, 'audit.view');
        $data = $r->validate([
            'event' => ['sometimes', 'string', 'max:80'],
            'result' => ['sometimes', Rule::in(['ok', 'error'])],
            'client_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'from' => ['sometimes', 'nullable', 'date'],
            'to' => ['sometimes', 'nullable', 'date'],
            'page' => ['sometimes', 'integer', 'min:1'],
        ]);
        $query = DB::table('audit_logs')->orderByDesc('id');
        if (! $actor->is_super_admin) {
            $query->whereIn('client_id', $access->clients($actor)->select('clients.id'));
        }
        if (filled($data['event'] ?? null)) {
            $query->where('event', $data['event']);
        }
        if (filled($data['result'] ?? null)) {
            $query->where('result', $data['result']);
        }
        if (array_key_exists('client_id', $data) && $data['client_id'] !== null) {
            $access->client($actor, (int) $data['client_id']);
            $query->where('client_id', (int) $data['client_id']);
        }
        if (filled($data['from'] ?? null)) {
            $query->where('created_at', '>=', CarbonImmutable::parse($data['from'])->startOfDay());
        }
        if (filled($data['to'] ?? null)) {
            $query->where('created_at', '<=', CarbonImmutable::parse($data['to'])->endOfDay());
        }

        return $query->paginate(50);
    }
}
