<?php

namespace App\Services;

use App\Models\Point;
use App\Models\TvCredential;
use App\Models\TvDevice;
use App\Models\TvPairing;
use App\Models\TvState;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class TvPairingService
{
    public function __construct(private Access $access, private Entitlement $entitlement, private TvCredentialService $credentials) {}

    public function start(array $data, Request $request): array
    {
        $publicId = (string) Str::uuid();
        $code = $this->code();
        $pollingSecret = Str::random(80);
        $pairing = TvPairing::create([
            'public_id' => $publicId,
            'code_display' => $code,
            'code_hash' => $this->digest($code),
            'polling_secret_hash' => $this->digest($pollingSecret),
            'orientation' => $data['orientation'],
            'status' => 'pending',
            'device_name' => filled($data['device_name'] ?? null) ? trim($data['device_name']) : null,
            'app_version' => $data['app_version'] ?? null,
            'browser' => $data['browser'] ?? null,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 1000),
            'expires_at' => now()->addMinutes($this->settingNumber('pairing_minutes', (int) config('indoor.tv.pairing_minutes', 60))),
        ]);

        return [
            'pairing_id' => $pairing->public_id,
            'code' => $pairing->code_display,
            'polling_secret' => $pollingSecret,
            'orientation' => $pairing->orientation,
            'expires_at' => $pairing->expires_at->toISOString(),
            'pairing_url' => $this->pairingUrl($pairing),
        ];
    }

    public function poll(string $publicId, string $secret): array
    {
        $pairing = $this->verified($publicId, $secret);
        $this->expire($pairing);
        $pairing->forceFill(['last_polled_at' => now(), 'poll_count' => $pairing->poll_count + 1])->saveQuietly();

        $response = [
            'pairing_id' => $pairing->public_id,
            'status' => $pairing->status,
            'code' => $pairing->code_display,
            'orientation' => $pairing->orientation,
            'expires_at' => $pairing->expires_at->toISOString(),
        ];
        if ($pairing->status === 'approved') {
            $response['tv_device_id'] = $pairing->tv_device_id;
            $response['device_token'] = $pairing->token_claimed_at === null && $pairing->delivery_token_ciphertext
                ? Crypt::decryptString($pairing->delivery_token_ciphertext) : null;
        }

        return $response;
    }

    public function claim(string $publicId, string $secret): array
    {
        $pairing = $this->verified($publicId, $secret);
        abort_unless($pairing->status === 'approved', 409, 'O pareamento ainda não foi aprovado.');
        $pairing->forceFill(['token_claimed_at' => $pairing->token_claimed_at ?? now(), 'delivery_token_ciphertext' => null])->save();

        return ['claimed' => true, 'tv_device_id' => $pairing->tv_device_id];
    }

    public function pending(User $actor): array
    {
        $this->expirePending();

        return TvPairing::query()->with(['client:id,name', 'point:id,name,unit_id', 'point.unit:id,name'])
            ->where('status', 'pending')->where('expires_at', '>', now())->latest('id')->paginate(25)
            ->through(fn (TvPairing $pairing): array => $this->presentAdmin($pairing));
    }

    public function approve(User $actor, string $publicId, array $data): array
    {
        return DB::transaction(function () use ($actor, $publicId, $data): array {
            $pairing = TvPairing::where('public_id', $publicId)->lockForUpdate()->firstOrFail();
            $this->expire($pairing);
            abort_unless($pairing->status === 'pending', 409, 'O pareamento não está aguardando aprovação.');
            abort_unless($pairing->expires_at->isFuture(), 409, 'O código de pareamento expirou.');
            abort_unless(hash_equals($pairing->code_hash, $this->digest(trim((string) $data['code']))), 422, 'O código informado não confere.');

            $client = $this->access->client($actor, (int) $data['client_id']);
            $point = Point::whereKey($data['point_id'])->where('client_id', $client->id)->firstOrFail();
            abort_if(! $point->active, 422, 'O ponto selecionado está inativo.');

            $device = null;
            if (! empty($data['tv_device_id'])) {
                $device = TvDevice::whereKey($data['tv_device_id'])->where('client_id', $client->id)->firstOrFail();
                abort_unless((int) $device->point_id === (int) $point->id, 422, 'A TV selecionada não pertence ao ponto informado.');
            } else {
                $this->entitlement->assertCanAdd($client, 'tvs');
                $device = TvDevice::create([
                    'client_id' => $client->id,
                    'point_id' => $point->id,
                    'name' => trim((string) ($data['name'] ?? $pairing->device_name ?? 'TV '.$pairing->code_display)),
                    'orientation' => $pairing->orientation,
                    'status' => 'active',
                    'active' => true,
                ]);
            }

            $device->forceFill(['orientation' => $pairing->orientation, 'status' => 'active', 'active' => true])->save();
            $issued = $this->credentials->issue($device, $actor);
            TvState::updateOrCreate(
                ['tv_device_id' => $device->id],
                ['client_id' => $client->id, 'authorization_status' => 'authorized', 'connectivity_status' => 'never_connected', 'playback_status' => 'waiting', 'content_mode' => 'neutral', 'orientation' => $device->orientation]
            );
            $pairing->forceFill([
                'status' => 'approved', 'client_id' => $client->id, 'point_id' => $point->id, 'tv_device_id' => $device->id,
                'approved_by' => $actor->id, 'approved_at' => now(), 'delivery_token_ciphertext' => Crypt::encryptString($issued['token']),
            ])->save();
            Audit::record('tv.pair.approved', $actor, $client->id, 'tv_pairing', $pairing->id, ['tv_device_id' => $device->id, 'token_version' => $issued['version']]);

            return ['pairing' => $this->presentAdmin($pairing->fresh(['client:id,name', 'point:id,name,unit_id', 'point.unit:id,name', 'device'])), 'tv' => $this->presentDevice($device->fresh(['point.unit']))];
        });
    }

    public function decline(User $actor, string $publicId): array
    {
        $pairing = TvPairing::where('public_id', $publicId)->where('status', 'pending')->firstOrFail();
        $pairing->forceFill(['status' => 'declined', 'declined_by' => $actor->id, 'declined_at' => now()])->save();
        Audit::record('tv.pair.declined', $actor, null, 'tv_pairing', $pairing->id);

        return $this->presentAdmin($pairing);
    }

    public function cancel(string $publicId, string $secret): array
    {
        $pairing = $this->verified($publicId, $secret);
        abort_if($pairing->status === 'approved', 409, 'Pareamento já aprovado.');
        $pairing->forceFill(['status' => 'cancelled', 'cancelled_at' => now()])->save();

        return ['cancelled' => true];
    }

    public function revoke(User $actor, TvDevice $device): array
    {
        $client = $this->access->client($actor, $device->client_id);
        DB::transaction(function () use ($actor, $device, $client): void {
            $this->credentials->revoke($device);
            $device->forceFill(['status' => 'disabled', 'active' => false])->save();
            TvState::updateOrCreate(['tv_device_id' => $device->id], ['client_id' => $client->id, 'authorization_status' => 'revoked', 'connectivity_status' => 'offline']);
            Audit::record('tv.credential.revoked', $actor, $client->id, 'tv_device', $device->id);
        });

        return $this->presentDevice($device->fresh(['point.unit', 'state', 'credential']));
    }

    public function presentAdmin(TvPairing $pairing): array
    {
        return [
            'pairing_id' => $pairing->public_id, 'code' => $pairing->code_display, 'status' => $pairing->status,
            'orientation' => $pairing->orientation, 'device_name' => $pairing->device_name, 'app_version' => $pairing->app_version,
            'browser' => $pairing->browser, 'expires_at' => $pairing->expires_at?->toISOString(), 'created_at' => $pairing->created_at?->toISOString(),
            'client_id' => $pairing->client_id, 'client_name' => $pairing->client?->name, 'point_id' => $pairing->point_id,
            'point_name' => $pairing->point?->name, 'unit_name' => $pairing->point?->unit?->name, 'tv_device_id' => $pairing->tv_device_id,
        ];
    }

    public function presentDevice(TvDevice $device): array
    {
        $device->loadMissing(['client:id,name', 'point:id,name,unit_id', 'point.unit:id,name', 'state', 'credential']);

        return [
            'id' => $device->id, 'client_id' => $device->client_id, 'client_name' => $device->client?->name,
            'point_id' => $device->point_id, 'point_name' => $device->point?->name, 'unit_name' => $device->point?->unit?->name,
            'name' => $device->name, 'orientation' => $device->orientation, 'status' => $device->status, 'active' => $device->active,
            'credential_version' => $device->credential?->token_version, 'credential_revoked_at' => $device->credential?->revoked_at?->toISOString(),
            'state' => $device->state ? [
                'connectivity_status' => $device->state->connectivity_status, 'authorization_status' => $device->state->authorization_status,
                'playback_status' => $device->state->playback_status, 'content_mode' => $device->state->content_mode,
                'last_seen_at' => $device->state->last_seen_at?->toISOString(), 'last_manifest_at' => $device->state->last_manifest_at?->toISOString(),
                'manifest_revision' => $device->state->manifest_revision, 'error_code' => $device->state->error_code,
            ] : null,
        ];
    }

    private function verified(string $publicId, string $secret): TvPairing
    {
        $pairing = TvPairing::where('public_id', $publicId)->firstOrFail();
        abort_unless($secret !== '' && hash_equals($pairing->polling_secret_hash, $this->digest($secret)), 404, 'Pareamento não encontrado.');

        return $pairing;
    }

    private function expire(TvPairing $pairing): void
    {
        if ($pairing->status === 'pending' && $pairing->expires_at->isPast()) {
            $pairing->forceFill(['status' => 'expired'])->save();
        }
    }

    private function expirePending(): void
    {
        TvPairing::where('status', 'pending')->where('expires_at', '<=', now())->update(['status' => 'expired', 'updated_at' => now()]);
    }

    private function digest(string $value): string
    {
        return hash_hmac('sha256', $value, (string) config('app.key'));
    }

    private function code(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = '';
        for ($i = 0; $i < 6; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $code;
    }

    private function pairingUrl(TvPairing $pairing): ?string
    {
        $base = trim((string) config('indoor.tv.player_url', ''));
        if ($base === '') {
            return null;
        }

        return rtrim($base, '/').'?pairing='.urlencode($pairing->public_id);
    }

    private function settingNumber(string $key, int $fallback): int
    {
        $value = DB::table('settings')->where('key', $key)->value('value');

        return $value === null ? $fallback : (int) json_decode($value, true);
    }
}
