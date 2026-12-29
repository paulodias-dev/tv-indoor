<?php

namespace Database\Seeders;

use App\Models\Role;
use App\Support\Permissions;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $roles = [
            ['code' => 'super-admin', 'name' => 'Administrador geral', 'scope' => 'matrix', 'permissions' => Permissions::all(), 'protected' => true],
            ['code' => 'matrix-operator', 'name' => 'Operador matriz', 'scope' => 'matrix', 'permissions' => ['dashboard.view', 'alert.view', 'alert.read', 'alert.resolve', 'clients.view', 'ads.view', 'ads.create', 'ads.update', 'ads.preview', 'ads.publish', 'ads.pause', 'ads.play', 'ads.reorder', 'media.view', 'media.upload', 'tv.view', 'tv.monitor', 'tv.play', 'tv.pause'], 'protected' => false],
            ['code' => 'client-admin', 'name' => 'Administrador cliente', 'scope' => 'client', 'permissions' => Permissions::SHARED, 'protected' => false],
            ['code' => 'client-operator', 'name' => 'Operador cliente', 'scope' => 'client', 'permissions' => ['tv.view', 'tv.play', 'tv.pause', 'tv.reorder'], 'protected' => false],
        ];
        foreach ($roles as $role) {
            Role::firstOrCreate(['code' => $role['code']], $role);
        }
        foreach (['billing_notice_days' => 5, 'billing_grace_days' => 5, 'billing_intermediate_notice_day' => 0, 'mercadopago.mode' => 'sandbox', 'pairing_minutes' => 60, 'heartbeat_seconds' => 60, 'offline_seconds' => 180, 'offline_grace_seconds' => 0,
            'bi_days' => 30, 'inactive_login_days' => 7, 'image_max_mb' => 10, 'video_max_mb' => 200, 'video_max_seconds' => 60, 'audio_max_mb' => 10,
            'audit_months' => 24, 'tv_session_days' => 30, 'playback_days' => 90, 'aggregate_months' => 12] as $key => $value) {
            if (! DB::table('settings')->where('key', $key)->exists()) {
                DB::table('settings')->insert(['key' => $key, 'value' => json_encode($value), 'secret' => false, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }
}
