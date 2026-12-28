<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

final class Audit
{
    public static function record(string $event, ?User $actor, ?int $clientId = null, ?string $entity = null, ?int $id = null, array $details = [], string $result = 'ok'): void
    {
        // chamadores passam apenas metadados explicitamente permitidos; nunca corpo de requisição.
        DB::table('audit_logs')->insert(['actor_id' => $actor?->id, 'client_id' => $clientId ?? $actor?->client_id,
            'event' => $event, 'request_id' => app()->runningInConsole() && ! app()->runningUnitTests() ? null : request()->attributes->get('request_id'), 'entity_type' => $entity, 'entity_id' => $id, 'details' => json_encode($details, JSON_THROW_ON_ERROR),
            'result' => $result, 'created_at' => now()]);
    }
}
