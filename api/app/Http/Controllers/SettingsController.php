<?php

namespace App\Http\Controllers;

use App\Services\Access;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class SettingsController extends Controller
{
    private const RULES = [
        'billing_notice_days' => 'integer|min:0|max:365', 'billing_grace_days' => 'integer|min:0|max:365', 'billing_intermediate_notice_day' => 'integer|min:0|max:365',
        'pairing_minutes' => 'integer|min:1|max:1440', 'heartbeat_seconds' => 'integer|min:10|max:3600',
        'offline_seconds' => 'integer|min:20|max:86400', 'offline_grace_seconds' => 'integer|min:0|max:86400', 'bi_days' => 'integer|min:1|max:365',
        'inactive_login_days' => 'integer|min:1|max:365', 'image_max_mb' => 'integer|min:1|max:1000',
        'video_max_mb' => 'integer|min:1|max:10000', 'video_max_seconds' => 'integer|min:1|max:3600', 'audio_max_mb' => 'integer|min:1|max:1000',
        'audit_months' => 'integer|min:1|max:120', 'tv_session_days' => 'integer|min:1|max:3650',
        'playback_days' => 'integer|min:1|max:3650', 'aggregate_months' => 'integer|min:1|max:120',
    ];

    private const OPTIONS = ['mercadopago.mode' => ['sandbox', 'production']];

    private const SECRETS = [
        'mercadopago.sandbox.access_token', 'mercadopago.production.access_token',
        'mercadopago.sandbox.public_key', 'mercadopago.production.public_key',
        'mercadopago.sandbox.webhook_secret', 'mercadopago.production.webhook_secret',
    ];

    public function index(Request $r)
    {
        app(Access::class)->require($r->user(), 'settings.global.manage');

        return DB::table('settings')->where('secret', false)->whereIn('key', [...array_keys(self::RULES), ...array_keys(self::OPTIONS)])->get(['key', 'value'])->map(fn ($s) => ['key' => $s->key, 'value' => json_decode($s->value, true)]);
    }

    public function update(Request $r, string $key)
    {
        $actor = $r->user();
        if (in_array($key, self::SECRETS, true)) {
            app(Access::class)->require($actor, 'integrations.configure');
            $value = Crypt::encryptString($r->validate(['value' => 'required|string|max:4096'])['value']);
            $secret = true;
        } elseif (isset(self::OPTIONS[$key])) {
            app(Access::class)->require($actor, 'integrations.configure');
            $value = $r->validate(['value' => ['required', 'string', Rule::in(self::OPTIONS[$key])]])['value'];
            $value = json_encode($value);
            $secret = false;
        } else {
            app(Access::class)->require($actor, 'settings.global.manage');
            abort_unless(isset(self::RULES[$key]), 404);
            $v = (int) $r->validate(['value' => 'required|'.self::RULES[$key]])['value'];
            $value = json_encode($v);
            $secret = false;
        }
        DB::transaction(function () use ($key, $value, $secret, $actor) {
            // serialize threshold changes under row locks
            $settings = DB::table('settings')->whereIn('key', ['heartbeat_seconds', 'offline_seconds'])->orderBy('key')->lockForUpdate()->pluck('value', 'key');
            if ($key === 'heartbeat_seconds' || $key === 'offline_seconds') {
                $settings[$key] = $value;
                abort_if((int) json_decode($settings['heartbeat_seconds'] ?? '60') >= (int) json_decode($settings['offline_seconds'] ?? '180'), 422, 'Offline deve ser maior que o heartbeat.');
            }
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => $value, 'secret' => $secret, 'updated_at' => now()]);
            Audit::record('settings.update', $actor, details: ['key' => $key, 'secret' => $secret]);
        });

        return response()->json(['key' => $key, 'configured' => true]);
    }

    public function secretStatus(Request $r)
    {
        app(Access::class)->require($r->user(), 'integrations.configure');

        return collect(self::SECRETS)->map(fn ($key) => ['key' => $key, 'configured' => DB::table('settings')->where('key', $key)->where('secret', true)->exists()]);
    }
}
