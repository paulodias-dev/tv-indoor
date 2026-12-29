<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Subscription;
use App\Models\TvDevice;
use App\Models\User;

final class Entitlement
{
    public function current(Client $client): ?Subscription
    {
        return $client->subscriptions()->whereIn('status', ['active', 'grace'])->latest('id')->first();
    }

    public function assertCanAdd(Client $client, string $resource): void
    {
        $subscription = $this->current($client);
        if (! $subscription) {
            // O cadastro operacional pode ser preparado antes da contratação.
            return;
        }

        $limit = $subscription->limits[$resource] ?? null;
        if ($limit === null) {
            return;
        }

        $count = match ($resource) {
            'users' => User::where('client_id', $client->id)->count(),
            'tvs' => TvDevice::where('client_id', $client->id)->count(),
            default => 0,
        };
        abort_if($count >= (int) $limit, 409, 'A cota contratada para este recurso foi atingida.');
    }
}
