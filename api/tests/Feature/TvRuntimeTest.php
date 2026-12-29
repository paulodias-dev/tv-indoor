<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

final class TvRuntimeTest extends TestCase
{
    use RefreshDatabase;

    private Client $client;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->client = Client::create(['name' => 'Mercado TV', 'status' => 'active', 'active' => true]);
        $this->admin = User::create([
            'name' => 'Administrador TV', 'email' => 'admin-tv@example.test', 'password' => 'test-secret-123456',
            'role_id' => Role::where('code', 'super-admin')->value('id'), 'is_super_admin' => true,
        ])->fresh();
    }

    public function test_pairing_is_approved_once_and_issues_isolated_tv_credential(): void
    {
        $started = $this->postJson('/api/v1/player/pairings', ['orientation' => 'vertical', 'device_name' => 'TV Hortifrúti', 'app_version' => '0.4.0'])->assertCreated()->json();
        $unit = $this->enter($this->admin)->postJson('/api/v1/clients/'.$this->client->id.'/units', ['name' => 'Loja Centro'])->assertCreated()->json();
        $point = $this->postJson('/api/v1/clients/'.$this->client->id.'/points', ['unit_id' => $unit['id'], 'name' => 'Hortifrúti', 'orientation' => 'vertical'])->assertCreated()->json();
        $this->getJson('/api/v1/tv-pairings')->assertOk()->assertJsonPath('data.0.code', $started['code']);

        $approved = $this->postJson('/api/v1/tv-pairings/'.$started['pairing_id'].'/approve', [
            'code' => $started['code'], 'client_id' => $this->client->id, 'point_id' => $point['id'],
        ])->assertOk()->json();
        $deviceId = $approved['tv']['id'];
        $this->assertSame('vertical', $approved['tv']['orientation']);

        $polled = $this->getJson('/api/v1/player/pairings/'.$started['pairing_id'].'?secret='.urlencode($started['polling_secret']))->assertOk()->json();
        $this->assertSame('approved', $polled['status']);
        $this->assertIsString($polled['device_token']);
        $token = $polled['device_token'];
        $this->postJson('/api/v1/player/pairings/'.$started['pairing_id'].'/claim', ['secret' => $started['polling_secret']])->assertOk()->assertJsonPath('claimed', true);
        $this->getJson('/api/v1/player/pairings/'.$started['pairing_id'].'?secret='.urlencode($started['polling_secret']))->assertOk()->assertJsonPath('device_token', null);

        $manifest = $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/player/manifest')->assertOk()->json();
        $this->assertSame($deviceId, $manifest['device_id']);
        $this->assertSame('vertical', $manifest['orientation']);
        $this->assertSame('neutral', $manifest['mode']);
        $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/api/v1/player/sessions', ['app_version' => '0.4.0'])->assertCreated();
        $this->postJson('/api/v1/tv-pairings/'.$started['pairing_id'].'/approve', [
            'code' => $started['code'], 'client_id' => $this->client->id, 'point_id' => $point['id'],
        ])->assertStatus(409);
    }

    public function test_heartbeat_events_commands_and_revocation_are_scoped(): void
    {
        [$token, $deviceId, $sessionId] = $this->approvedDevice();
        $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/api/v1/player/heartbeat', [
            'session_id' => $sessionId, 'playback_status' => 'playing', 'content_mode' => 'neutral', 'manifest_revision' => 'm0-c0',
        ])->assertOk()->assertJsonPath('connectivity_status', 'online');
        $event = ['event_id' => 'event-tv-1', 'event_type' => 'started', 'occurred_at' => now()->toISOString(), 'session_id' => $sessionId];
        $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/api/v1/player/playback-events', ['events' => [$event]])->assertOk()->assertJson(['accepted' => 1, 'duplicates' => 0]);
        $this->postJson('/api/v1/player/playback-events', ['events' => [$event]])->assertOk()->assertJson(['accepted' => 0, 'duplicates' => 1]);
        $this->assertDatabaseCount('tv_play_events', 1);

        $this->enter($this->admin)->postJson('/api/v1/tv-devices/'.$deviceId.'/commands', ['command_type' => 'pause', 'idempotency_key' => 'pause-once'])->assertOk()->assertJsonPath('command_type', 'pause');
        $commands = $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/player/commands')->assertOk()->json('commands');
        $this->assertCount(1, $commands);
        $this->postJson('/api/v1/player/commands/'.$commands[0]['id'].'/ack', ['status' => 'acknowledged', 'result' => ['applied' => true]])->assertOk()->assertJsonPath('status', 'acknowledged');
        $this->assertCount(1, $this->getJson('/api/v1/tv-devices/monitoring')->assertOk()->json('data'));

        $this->enter($this->admin)->postJson('/api/v1/tv-devices/'.$deviceId.'/revoke', ['confirm' => true])->assertOk()->assertJsonPath('state.authorization_status', 'revoked');
        $this->withHeader('Authorization', 'Bearer '.$token)->getJson('/api/v1/player/manifest')->assertUnauthorized();
    }

    private function approvedDevice(): array
    {
        $started = $this->postJson('/api/v1/player/pairings', ['orientation' => 'horizontal'])->assertCreated()->json();
        $this->enter($this->admin);
        $unit = $this->postJson('/api/v1/clients/'.$this->client->id.'/units', ['name' => 'Loja'])->assertCreated()->json();
        $point = $this->postJson('/api/v1/clients/'.$this->client->id.'/points', ['unit_id' => $unit['id'], 'name' => 'Caixa'])->assertCreated()->json();
        $approved = $this->postJson('/api/v1/tv-pairings/'.$started['pairing_id'].'/approve', ['code' => $started['code'], 'client_id' => $this->client->id, 'point_id' => $point['id']])->assertOk()->json();
        $token = $this->getJson('/api/v1/player/pairings/'.$started['pairing_id'].'?secret='.urlencode($started['polling_secret']))->assertOk()->json('device_token');
        $this->postJson('/api/v1/player/pairings/'.$started['pairing_id'].'/claim', ['secret' => $started['polling_secret']])->assertOk();
        $session = $this->withHeader('Authorization', 'Bearer '.$token)->postJson('/api/v1/player/sessions', [])->assertCreated()->json('session_id');

        return [$token, $approved['tv']['id'], $session];
    }

    private function enter(User $user): static
    {
        Auth::forgetGuards();

        return $this->actingAs($user, 'web')->withSession(['auth_version' => $user->auth_version])->withHeader('Origin', 'http://localhost');
    }
}
