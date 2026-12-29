<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Services\BillingProcessor;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class CommercialTest extends TestCase
{
    use RefreshDatabase;

    private Client $a;

    private Client $b;

    private User $admin;

    private User $clientUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->a = Client::create(['name' => 'Mercado A']);
        $this->b = Client::create(['name' => 'Mercado B']);
        $this->admin = $this->user('admin', 'super-admin');
        $this->admin->forceFill(['is_super_admin' => true])->save();
        $this->clientUser = $this->user('cliente-a', 'client-admin', $this->a);
    }

    public function test_client_billing_profile_units_points_and_tv_inventory_are_isolated(): void
    {
        $created = $this->enter($this->admin)->postJson('/api/v1/clients', [
            'name' => 'Novo cliente', 'responsible_name' => 'Responsável', 'phone' => '79999999999', 'email' => 'novo@example.test',
        ])->assertCreated()->json();
        $clientId = $created['id'];
        $this->putJson('/api/v1/clients/'.$clientId.'/billing-profile', $this->billing())->assertOk()->assertJsonPath('complete', true);
        $unit = $this->postJson('/api/v1/clients/'.$clientId.'/units', ['name' => 'Loja Centro', 'code' => 'CENTRO'])->assertCreated()->json();
        $point = $this->postJson('/api/v1/clients/'.$clientId.'/points', ['unit_id' => $unit['id'], 'name' => 'Hortifrúti', 'kind' => 'setor', 'orientation' => 'vertical'])->assertCreated()->json();
        $tv = $this->postJson('/api/v1/clients/'.$clientId.'/tv-devices', ['point_id' => $point['id'], 'name' => 'TV 01'])->assertCreated()->json();
        $this->assertSame('vertical', $tv['orientation']);
        $this->getJson('/api/v1/clients/'.$clientId)->assertOk()->assertJsonPath('points_count', 1)->assertJsonPath('tv_devices_count', 1);

    }

    public function test_branding_is_scoped_and_asset_stays_private(): void
    {
        Storage::fake('local');
        $this->enter($this->admin)->putJson('/api/v1/clients/'.$this->a->id.'/branding', [
            'display_name' => 'Mercado A', 'primary_color' => '#112233', 'secondary_color' => '#223344',
        ])->assertOk()->assertJsonPath('primary_color', '#112233');
        $this->post('/api/v1/clients/'.$this->a->id.'/branding/assets', [
            'asset_type' => 'logo', 'asset' => UploadedFile::fake()->image('logo.png', 400, 300),
        ])->assertOk();
        $this->get('/api/v1/clients/'.$this->a->id.'/branding/assets/logo')->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get('/storage/branding/clients/'.$this->a->id.'/logo.jpg')->assertNotFound();
    }

    public function test_client_user_cannot_read_another_client(): void
    {
        $this->enter($this->clientUser)->getJson('/api/v1/clients/'.$this->b->id)->assertNotFound();
        $this->postJson('/api/v1/clients/'.$this->b->id.'/units', ['name' => 'Invasão'])->assertNotFound();
    }

    public function test_client_update_does_not_reset_cadastral_status(): void
    {
        $client = Client::create(['name' => 'Prospectivo', 'status' => 'active', 'active' => true]);

        $this->enter($this->admin)->putJson('/api/v1/clients/'.$client->id, ['name' => 'Prospectivo atualizado'])
            ->assertOk()->assertJsonPath('status', 'active');
        $this->assertDatabaseHas('clients', ['id' => $client->id, 'status' => 'active']);
    }

    public function test_plan_version_subscription_snapshot_quota_and_activation_gate(): void
    {
        $payload = ['code' => 'essencial', 'name' => 'Essencial', 'description' => 'Plano configurável', 'price_cents' => 19900,
            'billing_period' => 'monthly', 'max_tvs' => 2, 'max_users' => 3, 'max_media' => 10, 'storage_bytes' => 10485760, 'features' => ['preview' => true]];
        $plan = $this->enter($this->admin)->postJson('/api/v1/plans', $payload)->assertCreated()->json();
        $versionId = $plan['current_version']['id'];
        $this->postJson('/api/v1/clients/'.$this->a->id.'/subscriptions', ['plan_version_id' => $versionId, 'due_at' => now()->addDays(10)->toISOString(), 'status' => 'active'])->assertUnprocessable();
        $this->putJson('/api/v1/clients/'.$this->a->id.'/billing-profile', $this->billing())->assertOk();
        $subscription = $this->postJson('/api/v1/clients/'.$this->a->id.'/subscriptions', ['plan_version_id' => $versionId, 'due_at' => now()->addDays(10)->toISOString(), 'status' => 'active'])->assertCreated()->json();
        $this->assertSame(19900, $subscription['price_cents']);
        $this->assertSame(19900, $subscription['invoices'][0]['amount_cents']);
        $this->putJson('/api/v1/plans/'.$plan['id'], [...$payload, 'price_cents' => 29900])->assertOk();
        $this->assertSame(19900, $subscription['price_cents']);

        $unit = $this->postJson('/api/v1/clients/'.$this->a->id.'/units', ['name' => 'Unidade'])->json();
        $point = $this->postJson('/api/v1/clients/'.$this->a->id.'/points', ['unit_id' => $unit['id'], 'name' => 'Ponto'])->json();
        $this->postJson('/api/v1/clients/'.$this->a->id.'/tv-devices', ['point_id' => $point['id'], 'name' => 'TV 01'])->assertCreated();
        $this->postJson('/api/v1/clients/'.$this->a->id.'/tv-devices', ['point_id' => $point['id'], 'name' => 'TV 02'])->assertCreated();
        $this->postJson('/api/v1/clients/'.$this->a->id.'/tv-devices', ['point_id' => $point['id'], 'name' => 'TV 03'])->assertStatus(409);
    }

    public function test_checkout_pix_webhook_is_authenticated_and_idempotent(): void
    {
        $this->enter($this->admin);
        $this->putJson('/api/v1/clients/'.$this->a->id.'/billing-profile', $this->billing());
        $plan = $this->postJson('/api/v1/plans', ['code' => 'pix', 'name' => 'Pix', 'price_cents' => 9900, 'billing_period' => 'monthly'])->json();
        $subscription = $this->postJson('/api/v1/clients/'.$this->a->id.'/subscriptions', ['plan_version_id' => $plan['current_version']['id'], 'due_at' => now()->addDays(5)->toISOString(), 'status' => 'active'])->json();
        $invoiceId = $subscription['invoices'][0]['id'];
        DB::table('settings')->updateOrInsert(['key' => 'mercadopago.sandbox.access_token'], ['value' => Crypt::encryptString('token'), 'secret' => true, 'updated_at' => now(), 'created_at' => now()]);
        DB::table('settings')->updateOrInsert(['key' => 'mercadopago.sandbox.webhook_secret'], ['value' => Crypt::encryptString('webhook-secret'), 'secret' => true, 'updated_at' => now(), 'created_at' => now()]);
        Http::fake([
            'https://api.mercadopago.com/checkout/preferences' => Http::response(['id' => 'pref-1', 'init_point' => 'https://mp.example/checkout'], 201),
            'https://api.mercadopago.com/v1/payment_methods' => Http::response([], 200),
            'https://api.mercadopago.com/v1/payments/123' => Http::response(['id' => 123, 'status' => 'approved', 'transaction_amount' => 99, 'currency_id' => 'BRL', 'external_reference' => 'invoice:'.$invoiceId], 200),
        ]);
        $this->postJson('/api/v1/invoices/'.$invoiceId.'/checkout')->assertOk()->assertJsonPath('payment_url', 'https://mp.example/checkout');
        $requestId = 'req-'.Str::random(8);
        $timestamp = (string) now()->timestamp;
        $manifest = 'id:123;request-id:'.$requestId.';ts:'.$timestamp.';';
        $signature = 'ts='.$timestamp.',v1='.hash_hmac('sha256', $manifest, 'webhook-secret');
        $payload = ['id' => 'event-123', 'type' => 'payment', 'action' => 'payment.updated', 'data' => ['id' => '123']];
        $this->withHeaders(['x-signature' => $signature, 'x-request-id' => $requestId])->postJson('/api/v1/webhooks/mercadopago?data.id=123', $payload)->assertOk();
        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'status' => 'paid']);
        $this->assertDatabaseHas('subscriptions', ['id' => $subscription['id'], 'status' => 'active']);
        $this->withHeaders(['x-signature' => $signature, 'x-request-id' => $requestId])->postJson('/api/v1/webhooks/mercadopago?data.id=123', $payload)->assertJson(['duplicate' => true]);
        $this->assertDatabaseCount('payments', 1);
    }

    public function test_webhook_does_not_confirm_without_exact_provider_amount_and_currency(): void
    {
        $this->enter($this->admin);
        $this->putJson('/api/v1/clients/'.$this->a->id.'/billing-profile', $this->billing());
        $plan = $this->postJson('/api/v1/plans', ['code' => 'strict-payment', 'name' => 'Strict payment', 'price_cents' => 9900, 'billing_period' => 'monthly'])->json();
        $subscription = $this->postJson('/api/v1/clients/'.$this->a->id.'/subscriptions', [
            'plan_version_id' => $plan['current_version']['id'], 'due_at' => now()->addDays(5)->toISOString(), 'status' => 'active',
        ])->json();
        $invoiceId = $subscription['invoices'][0]['id'];
        DB::table('settings')->updateOrInsert(['key' => 'mercadopago.sandbox.access_token'], ['value' => Crypt::encryptString('token'), 'secret' => true, 'updated_at' => now(), 'created_at' => now()]);
        DB::table('settings')->updateOrInsert(['key' => 'mercadopago.sandbox.webhook_secret'], ['value' => Crypt::encryptString('webhook-secret'), 'secret' => true, 'updated_at' => now(), 'created_at' => now()]);
        Http::fake(['https://api.mercadopago.com/v1/payments/321' => Http::response([
            'id' => 321, 'status' => 'approved', 'external_reference' => 'invoice:'.$invoiceId,
        ], 200)]);

        $requestId = 'req-'.Str::random(8);
        $timestamp = (string) now()->timestamp;
        $manifest = 'id:321;request-id:'.$requestId.';ts:'.$timestamp.';';
        $signature = 'ts='.$timestamp.',v1='.hash_hmac('sha256', $manifest, 'webhook-secret');
        $payload = ['id' => 'event-strict-321', 'type' => 'payment', 'action' => 'payment.updated', 'data' => ['id' => '321']];

        $this->withHeaders(['x-signature' => $signature, 'x-request-id' => $requestId])
            ->postJson('/api/v1/webhooks/mercadopago?data.id=321', $payload)->assertOk();

        $this->assertDatabaseHas('invoices', ['id' => $invoiceId, 'status' => 'open']);
        $this->assertDatabaseHas('payments', ['invoice_id' => $invoiceId, 'external_id' => '321', 'status' => 'amount_mismatch']);
    }

    public function test_billing_processor_queues_once_and_suspends_after_tolerance(): void
    {
        $this->enter($this->admin);
        Notification::fake();
        $this->putJson('/api/v1/clients/'.$this->a->id.'/billing-profile', $this->billing());
        $plan = $this->postJson('/api/v1/plans', ['code' => 'atraso', 'name' => 'Atraso', 'price_cents' => 10000, 'billing_period' => 'monthly'])->json();
        $subscription = $this->postJson('/api/v1/clients/'.$this->a->id.'/subscriptions', ['plan_version_id' => $plan['current_version']['id'], 'due_at' => now()->subDays(6)->toISOString(), 'status' => 'active'])->json();
        $result = app(BillingProcessor::class)->process();
        $this->assertGreaterThanOrEqual(1, $result['notifications_queued']);
        $this->assertDatabaseHas('subscriptions', ['id' => $subscription['id'], 'status' => 'suspended']);
        $this->assertDatabaseCount('billing_notifications', 3);
        app(BillingProcessor::class)->process();
        $this->assertDatabaseCount('billing_notifications', 3);
    }

    private function billing(): array
    {
        return ['tax_id' => '529.982.247-25', 'legal_name' => 'Mercado A LTDA', 'email' => 'financeiro@mercado-a.test', 'postal_code' => '49000000',
            'street' => 'Rua Teste', 'number' => '100', 'complement' => null, 'neighborhood' => 'Centro', 'city' => 'Aracaju', 'state' => 'se', 'country' => 'br'];
    }

    private function user(string $name, string $role, ?Client $client = null): User
    {
        return User::create(['name' => $name, 'email' => $name.'@example.test', 'password' => 'test-secret-123456', 'role_id' => Role::where('code', $role)->firstOrFail()->id, 'client_id' => $client?->id])->fresh();
    }

    private function enter(User $user): static
    {
        Auth::forgetGuards();

        return $this->actingAs($user, 'web')->withSession(['auth_version' => $user->auth_version])->withHeader('Origin', 'http://localhost');
    }
}
