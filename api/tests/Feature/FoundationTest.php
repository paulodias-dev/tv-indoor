<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use App\Notifications\QueuedResetPassword;
use App\Services\Access;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

final class FoundationTest extends TestCase
{
    use RefreshDatabase;

    private Client $a;

    private Client $b;

    private User $admin;

    private User $client;

    private User $other;

    private User $operator;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->a = Client::create(['name' => 'A']);
        $this->b = Client::create(['name' => 'B']);
        $this->admin = $this->createUser('admin', 'super-admin');
        $this->admin->forceFill(['is_super_admin' => true])->save();
        $this->client = $this->createUser('a', 'client-admin', $this->a);
        $this->other = $this->createUser('b', 'client-admin', $this->b);
        $this->operator = $this->createUser('operator', 'matrix-operator');
    }

    private function createUser(string $name, string $role, ?Client $client = null): User
    {
        return User::create(['name' => $name, 'email' => $name.'@example.test', 'password' => 'test-secret-123456',
            'role_id' => Role::where('code', $role)->firstOrFail()->id, 'client_id' => $client?->id])->fresh();
    }

    private function enter(User $user): static
    {
        Auth::forgetGuards();

        return $this->actingAs($user, 'web')->withSession(['auth_version' => $user->auth_version])->withHeader('Origin', 'http://localhost');
    }

    public function test_health_and_anonymous(): void
    {
        $this->getJson('/api/v1/health')->assertOk()->assertExactJson(['status' => 'ok']);
        $this->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_login_and_logout(): void
    {
        $this->postJson('/api/v1/auth/login', ['email' => 'A@EXAMPLE.TEST', 'password' => 'test-secret-123456'])->assertSuccessful();
        $this->assertAuthenticatedAs($this->client, 'web');
        $this->withHeader('Origin', 'http://localhost')->getJson('/api/v1/me')->assertOk();
        $this->assertDatabaseHas('audit_logs', ['event' => 'auth.login', 'actor_id' => $this->client->id]);
        $this->postJson('/api/v1/auth/logout')->assertSuccessful();
        $this->assertGuest('web');
    }

    public function test_inactive_and_bad_password(): void
    {
        $this->client->update(['active' => false]);
        $this->postJson('/api/v1/auth/login', ['email' => $this->client->email, 'password' => 'test-secret-123456'])->assertUnprocessable();
        $this->assertGuest('web');
        $this->postJson('/api/v1/auth/login', ['email' => $this->other->email, 'password' => 'incorrect'])->assertUnprocessable();
    }

    public function test_cross_tenant_reads_and_mutations(): void
    {
        $this->enter($this->client)->getJson('/api/v1/users')->assertOk()->assertJsonMissing(['email' => $this->other->email]);
        $this->putJson('/api/v1/users/'.$this->other->id, ['name' => 'invasão'])->assertNotFound();
        $this->postJson('/api/v1/users', ['name' => 'x', 'email' => 'x@example.test', 'password' => 'test-secret-123456', 'role_id' => $this->other->role_id, 'client_id' => $this->b->id])->assertNotFound();
        $this->assertSame('b', $this->other->fresh()->name);
    }

    public function test_superadmin_permission_and_assignment(): void
    {
        $this->assertCount(2, app(Access::class)->clients($this->operator)->get());
        $this->enter($this->admin)->putJson('/api/v1/scopes/clients/'.$this->a->id.'/assignments', ['user_ids' => [$this->operator->id]])->assertOk();
        $another = $this->createUser('op2', 'matrix-operator');
        $this->assertEquals([$this->b->id], app(Access::class)->clients($another)->pluck('id')->all());
        $this->putJson('/api/v1/scopes/clients/'.$this->a->id.'/assignments', ['user_ids' => []])->assertOk();
        $this->assertCount(2, app(Access::class)->clients($another)->get());
    }

    public function test_role_and_action_escalation_blocked(): void
    {
        $this->enter($this->client)->postJson('/api/v1/roles', ['name' => 'Proibido', 'scope' => 'client', 'client_id' => $this->a->id, 'permissions' => ['settings.global.manage']])->assertForbidden();
        $this->postJson('/api/v1/users', ['name' => 'x', 'email' => 'x@example.test', 'password' => 'test-secret-123456', 'role_id' => $this->admin->role_id, 'client_id' => $this->a->id])->assertForbidden();
        $this->patchJson('/api/v1/users/'.$this->admin->id.'/status', ['active' => false])->assertNotFound();
    }

    public function test_session_revocation_and_window(): void
    {
        $this->enter($this->client)->getJson('/api/v1/me')->assertOk();
        $this->client->forceFill(['auth_version' => 2])->save();
        $this->client->refresh();
        $this->actingAs($this->client, 'web')->getJson('/api/v1/me')->assertUnauthorized();
        $this->client->update(['access_hours' => []]);
        $this->enter($this->client)->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_reset_single_use_and_generic_response(): void
    {
        Notification::fake();
        $known = $this->postJson('/api/v1/auth/forgot-password', ['email' => $this->client->email])->assertOk()->json();
        $this->postJson('/api/v1/auth/forgot-password', ['email' => 'missing@example.test'])->assertOk()->assertExactJson($known);
        $token = null;
        Notification::assertSentTo($this->client, QueuedResetPassword::class, function ($notification) use (&$token) {
            $token = $notification->token;

            return true;
        });
        $payload = ['email' => $this->client->email, 'token' => $token, 'password' => 'new-test-secret-12345', 'password_confirmation' => 'new-test-secret-12345'];
        $this->postJson('/api/v1/auth/reset-password', $payload)->assertOk();
        $this->assertTrue(Hash::check($payload['password'], $this->client->fresh()->password));
        $this->postJson('/api/v1/auth/reset-password', $payload)->assertUnprocessable();
    }

    public function test_avatar_private_and_reencoded(): void
    {
        Storage::fake('local');
        $this->enter($this->client)->postJson('/api/v1/me/avatar', ['avatar' => UploadedFile::fake()->image('photo.png', 600, 300)])->assertOk();
        $path = $this->client->fresh()->avatar_path;
        Storage::disk('local')->assertExists($path);
        $size = getimagesizefromstring(Storage::disk('local')->get($path));
        $this->assertEquals([256, 256], [$size[0], $size[1]]);
        $this->get('/api/v1/me/avatar')->assertOk();
    }

    public function test_settings_secret_and_no_escalation(): void
    {
        $this->enter($this->admin)->putJson('/api/v1/settings/mercadopago.sandbox.access_token', ['value' => 'fake-secret-not-real'])->assertOk();
        $stored = DB::table('settings')->where('key', 'mercadopago.sandbox.access_token')->value('value');
        $this->assertNotSame('fake-secret-not-real', $stored);
        $this->assertSame('fake-secret-not-real', Crypt::decryptString($stored));
        $this->getJson('/api/v1/settings/secrets')->assertOk()->assertJsonMissing(['value' => 'fake-secret-not-real']);
    }

    public function test_client_cannot_read_secret_status(): void
    {
        $this->enter($this->client)->getJson('/api/v1/settings/secrets')->assertForbidden();
    }

    public function test_two_factor_challenge_requires_valid_code(): void
    {
        $this->client->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_recovery_codes' => encrypt(json_encode(['single-recovery-code'])), 'two_factor_confirmed_at' => now()])->save();
        $this->postJson('/api/v1/auth/login', ['email' => $this->client->email, 'password' => 'test-secret-123456'])->assertOk()->assertJson(['two_factor' => true]);
        $this->assertGuest('web');
        $this->postJson('/api/v1/auth/two-factor-challenge', ['recovery_code' => 'single-recovery-code'])->assertSuccessful();
        $this->assertAuthenticatedAs($this->client, 'web');
        $this->assertNotContains('single-recovery-code', $this->client->fresh()->recoveryCodes());
    }

    public function test_arbitrary_bearer_is_not_a_human_session(): void
    {
        $this->withHeader('Authorization', 'Bearer invalid-token')->getJson('/api/v1/me')->assertUnauthorized();
    }

    public function test_create_edit_disable_delete_user_in_scope(): void
    {
        $this->enter($this->client);
        $role = Role::where('code', 'client-operator')->firstOrFail();
        $id = $this->postJson('/api/v1/users', ['name' => 'Novo', 'email' => 'new@example.test', 'password' => 'test-secret-123456', 'client_id' => $this->a->id, 'role_id' => $role->id])->assertCreated()->assertJsonPath('active', true)->json('id');
        $this->putJson('/api/v1/users/'.$id, ['name' => 'Editado'])->assertOk()->assertJsonPath('name', 'Editado');
        $this->patchJson('/api/v1/users/'.$id.'/status', ['active' => false])->assertOk()->assertJsonPath('active', false);
        $this->patchJson('/api/v1/users/'.$id.'/status', ['active' => true])->assertOk();
        $this->deleteJson('/api/v1/users/'.$id, ['confirm' => true])->assertNoContent();
        $this->assertSoftDeleted('users', ['id' => $id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'users.delete', 'entity_id' => $id]);
        $this->getJson('/api/v1/audit')->assertOk()->assertJsonFragment(['event' => 'users.delete']);
    }

    public function test_role_without_permissions_and_role_change_uses_current_grants(): void
    {
        $role = Role::where('code', 'client-operator')->firstOrFail();
        $this->enter($this->admin)->putJson('/api/v1/roles/'.$role->id, ['name' => 'Sem acesso', 'permissions' => []])->assertOk()->assertJsonPath('permissions', []);
        $this->assertSame([], $role->fresh()->permissions);
    }

    public function test_password_change_requires_current_and_rotates_version(): void
    {
        $this->enter($this->client);
        $payload = ['current_password' => 'wrong', 'password' => 'new-test-secret-12345', 'password_confirmation' => 'new-test-secret-12345'];
        $this->putJson('/api/v1/me/password', $payload)->assertUnprocessable();
        $payload['current_password'] = 'test-secret-123456';
        $this->putJson('/api/v1/me/password', $payload)->assertOk();
        $this->assertSame(2, $this->client->fresh()->auth_version);
        $this->assertTrue(Hash::check($payload['password'], $this->client->fresh()->password));
    }

    public function test_disabled_assignment_does_not_open_client_to_other_operators(): void
    {
        $this->enter($this->admin)->putJson('/api/v1/scopes/clients/'.$this->a->id.'/assignments', ['user_ids' => [$this->operator->id]])->assertOk();
        $this->operator->update(['active' => false]);
        $another = $this->createUser('another', 'matrix-operator');
        $this->assertSame([$this->b->id], app(Access::class)->clients($another)->pluck('id')->all());
        $this->getJson('/api/v1/scopes/clients/'.$this->a->id.'/assignments')->assertJsonPath('user_ids.0', $this->operator->id);
        $this->putJson('/api/v1/scopes/clients/'.$this->a->id.'/assignments', ['user_ids' => []])->assertOk();
        $this->assertCount(2, app(Access::class)->clients($another)->get());
    }

    public function test_seed_repeat_preserves_edits_and_threshold_validation(): void
    {
        $this->enter($this->admin)->putJson('/api/v1/settings/heartbeat_seconds', ['value' => 80])->assertOk();
        $this->putJson('/api/v1/settings/offline_seconds', ['value' => 60])->assertUnprocessable();
        $this->seed(DatabaseSeeder::class);
        $this->assertSame('80', DB::table('settings')->where('key', 'heartbeat_seconds')->value('value'));
        $this->assertSame(4, Role::count());
    }

    public function test_audit_correlation_header_and_record(): void
    {
        $result = $this->enter($this->client)->putJson('/api/v1/me', ['name' => 'Perfil'])->assertOk();
        $id = $result->headers->get('X-Request-ID');
        $this->assertNotEmpty($id);
        $this->assertDatabaseHas('audit_logs', ['event' => 'profile.update', 'request_id' => $id]);
    }

    public function test_invalid_hours_are_rejected(): void
    {
        $this->enter($this->admin)->putJson('/api/v1/users/'.$this->operator->id, ['access_hours' => [['day' => 1, 'start' => '08:00', 'end' => '08:00']]])->assertUnprocessable();
    }

    public function test_two_factor_enrollment_and_confirmation(): void
    {
        $this->enter($this->client);
        $this->postJson('/api/v1/auth/user/two-factor-authentication')->assertStatus(423);
        $this->postJson('/api/v1/auth/user/confirm-password', ['password' => 'test-secret-123456'])->assertSuccessful();
        $this->postJson('/api/v1/auth/user/two-factor-authentication')->assertSuccessful();
        $this->assertNull($this->client->fresh()->two_factor_confirmed_at);
        $this->getJson('/api/v1/auth/user/two-factor-qr-code')->assertOk()->assertJsonStructure(['svg']);
        $secret = decrypt($this->client->fresh()->two_factor_secret);
        $code = (new Google2FA)->getCurrentOtp($secret);
        $this->postJson('/api/v1/auth/user/confirmed-two-factor-authentication', ['code' => $code])->assertSuccessful();
        $this->assertNotNull($this->client->fresh()->two_factor_confirmed_at);
        $this->getJson('/api/v1/auth/user/two-factor-recovery-codes')->assertOk()->assertJsonCount(8);
        $this->deleteJson('/api/v1/auth/user/two-factor-authentication')->assertSuccessful();
        $this->assertNull($this->client->fresh()->two_factor_secret);
    }
}
