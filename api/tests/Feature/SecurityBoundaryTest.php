<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class SecurityBoundaryTest extends TestCase
{
    use RefreshDatabase;

    private Client $a;

    private Client $b;

    private User $clientUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->a = Client::create(['name' => 'Mercado A', 'status' => 'active', 'active' => true]);
        $this->b = Client::create(['name' => 'Mercado B', 'status' => 'active', 'active' => true]);
        $this->clientUser = User::create([
            'name' => 'Security client', 'email' => 'security-client@example.test', 'password' => 'test-secret-123456',
            'role_id' => Role::where('code', 'client-admin')->value('id'), 'client_id' => $this->a->id,
        ])->fresh();
    }

    public function test_anonymous_and_client_cannot_cross_global_security_surfaces(): void
    {
        $this->getJson('/api/v1/settings')->assertUnauthorized();
        $this->getJson('/api/v1/clients/'.$this->b->id)->assertUnauthorized();

        $this->enter($this->clientUser)->getJson('/api/v1/settings')->assertForbidden();
        $this->getJson('/api/v1/settings/secrets')->assertForbidden();
        $this->putJson('/api/v1/settings/mercadopago.mode', ['value' => 'production'])->assertForbidden();
        $this->getJson('/api/v1/clients/'.$this->b->id)->assertNotFound();
    }

    public function test_invalid_gateway_signature_is_rejected_before_provider_lookup(): void
    {
        DB::table('settings')->updateOrInsert([
            'key' => 'mercadopago.sandbox.webhook_secret',
        ], [
            'value' => Crypt::encryptString('webhook-secret'), 'secret' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        Http::fake();

        $this->withHeaders(['x-signature' => 'ts=1,v1=invalid', 'x-request-id' => 'qa-request'])
            ->postJson('/api/v1/webhooks/mercadopago?data.id=321', [
                'id' => 'qa-event', 'type' => 'payment', 'data' => ['id' => '321'],
            ])->assertUnauthorized();

        Http::assertNothingSent();
    }

    public function test_player_credential_cannot_authenticate_human_panel(): void
    {
        $this->withHeader('Authorization', 'Bearer device-token-not-a-human-session')
            ->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_api_emits_security_headers_without_hsts_over_http(): void
    {
        $response = $this->getJson('/api/v1/health')->assertOk();

        $response->assertHeader('X-Content-Type-Options', 'nosniff');
        $response->assertHeader('X-Frame-Options', 'DENY');
        $response->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->assertHeader('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=()');
        $response->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'; base-uri 'none'");
        $this->assertFalse($response->headers->has('Strict-Transport-Security'));
    }

    private function enter(User $user): static
    {
        Auth::forgetGuards();

        return $this->actingAs($user, 'web')->withSession(['auth_version' => $user->auth_version])->withHeader('Origin', 'http://localhost');
    }
}
