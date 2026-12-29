<?php

namespace App\Services;

use App\Models\TvCredential;
use App\Models\TvDevice;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

final class TvCredentialService
{
    public function issue(TvDevice $device, ?User $actor = null): array
    {
        $token = Str::random(96);
        $credential = $device->credential()->first();
        $version = ($credential?->token_version ?? 0) + 1;

        $credential = TvCredential::updateOrCreate(
            ['tv_device_id' => $device->id],
            [
                'token_prefix' => substr($token, 0, 20),
                'token_hash' => Hash::make($token),
                'token_version' => $version,
                'issued_at' => now(),
                'last_used_at' => null,
                'revoked_at' => null,
                'issued_by' => $actor?->id,
            ]
        );

        return ['token' => $token, 'credential' => $credential, 'version' => $version];
    }

    public function resolve(string $token): ?TvCredential
    {
        if ($token === '' || strlen($token) > 200) {
            return null;
        }

        $prefix = substr($token, 0, 20);
        $credential = TvCredential::with(['device.client', 'device.point.unit'])
            ->where('token_prefix', $prefix)
            ->whereNull('revoked_at')
            ->first();
        if (! $credential || ! Hash::check($token, $credential->token_hash)) {
            return null;
        }

        if ($credential->device->trashed() || $credential->device->status === 'disabled') {
            return null;
        }

        $heartbeat = $this->settingNumber('heartbeat_seconds', 60);
        if (! $credential->last_used_at || $credential->last_used_at->lt(now()->subSeconds($heartbeat))) {
            $credential->forceFill(['last_used_at' => now()])->saveQuietly();
        }

        return $credential;
    }

    public function revoke(TvDevice $device): ?TvCredential
    {
        $credential = $device->credential()->first();
        if ($credential) {
            $credential->forceFill(['revoked_at' => now()])->save();
        }

        return $credential;
    }

    private function settingNumber(string $key, int $fallback): int
    {
        $value = \Illuminate\Support\Facades\DB::table('settings')->where('key', $key)->value('value');

        return $value === null ? $fallback : (int) json_decode($value, true);
    }
}
