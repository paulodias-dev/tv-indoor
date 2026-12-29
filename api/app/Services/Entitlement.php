<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Subscription;
use App\Models\TvDevice;
use App\Models\User;
use App\Models\MediaAsset;
use App\Models\MediaObject;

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

    public function assertCanUpload(Client $client, int $bytes): void
    {
        $subscription = $client->subscriptions()->whereIn('status', ['active', 'grace'])->latest('id')->lockForUpdate()->first();
        if (! $subscription) {
            return;
        }
        $limits = $subscription->limits ?? [];
        if (isset($limits['media'])) {
            $count = MediaAsset::where('client_id', $client->id)->count();
            abort_if($count >= (int) $limits['media'], 409, 'A cota contratada de mídias foi atingida.');
        }
        if (isset($limits['storage_bytes'])) {
            $used = MediaObject::query()->join('media_assets', 'media_assets.id', '=', 'media_objects.media_asset_id')
                ->where('media_assets.client_id', $client->id)->where('media_objects.status', 'active')->sum('media_objects.bytes');
            abort_if(((int) $used + $bytes) > (int) $limits['storage_bytes'], 409, 'A cota de armazenamento contratada foi atingida.');
        }
    }
}
