<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Point;
use App\Models\Role;
use App\Models\TvDevice;
use App\Models\TvPlayEvent;
use App\Models\Unit;
use App\Models\User;
use App\Services\BiAggregationService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class BiOperationTest extends TestCase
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
        $this->a = Client::create(['name' => 'Mercado A', 'status' => 'active', 'active' => true]);
        $this->b = Client::create(['name' => 'Mercado B', 'status' => 'active', 'active' => true]);
        $this->admin = $this->user('bi-admin', 'super-admin');
        $this->admin->forceFill(['is_super_admin' => true])->save();
        $this->clientUser = $this->user('bi-client-a', 'client-admin', $this->a);
    }

    public function test_dashboard_is_scoped_and_alert_detection_is_idempotent(): void
    {
        $this->tv($this->a);

        $this->enter($this->admin)->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('widgets.clients.active', 2)
            ->assertJsonPath('widgets.tvs.registered', 1);
        $alertCount = DB::table('bi_alerts')->count();

        $this->getJson('/api/v1/dashboard')->assertOk();
        $this->assertSame($alertCount, DB::table('bi_alerts')->count());

        $this->enter($this->clientUser)->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertJsonPath('top_clients.0.client_id', $this->a->id)
            ->assertJsonMissing(['client_name' => $this->b->name]);
        $this->getJson('/api/v1/dashboard/drilldowns/clients')->assertOk()->assertJsonMissing(['name' => $this->b->name]);
    }

    public function test_alert_read_and_resolve_are_audited_and_permissioned(): void
    {
        $this->tv($this->a);
        $this->enter($this->admin)->getJson('/api/v1/dashboard')->assertOk();
        $alert = DB::table('bi_alerts')->where('client_id', $this->a->id)->firstOrFail();

        $this->patchJson('/api/v1/alerts/'.$alert->id.'/read')->assertOk()->assertJsonPath('id', $alert->id);
        $this->assertDatabaseHas('bi_alerts', ['id' => $alert->id, 'read_by' => $this->admin->id]);
        $this->patchJson('/api/v1/alerts/'.$alert->id.'/resolve')->assertOk()->assertJsonPath('status', 'resolved');
        $this->assertDatabaseHas('audit_logs', ['event' => 'bi.alert.read', 'entity_id' => $alert->id]);
        $this->assertDatabaseHas('audit_logs', ['event' => 'bi.alert.resolved', 'entity_id' => $alert->id]);
    }

    public function test_playback_is_aggregated_once_by_day_and_scope(): void
    {
        $tv = $this->tv($this->a);
        $day = now()->subDay()->startOfDay();
        TvPlayEvent::create([
            'tv_device_id' => $tv->id, 'client_id' => $this->a->id, 'event_id' => 'bi-event-1',
            'event_type' => 'completed', 'occurred_at' => $day->addHours(8), 'received_at' => $day->addHours(8)->addSecond(),
            'duration_ms' => 60000, 'payload' => [],
        ]);

        $result = app(BiAggregationService::class)->aggregate($day, $this->admin);
        $this->assertSame(1, $result['rows']);
        app(BiAggregationService::class)->aggregate($day, $this->admin);
        $this->assertDatabaseCount('bi_playback_daily', 1);
        $this->assertDatabaseHas('bi_playback_daily', ['client_id' => $this->a->id, 'completed_count' => 1, 'duration_ms' => 60000]);
    }

    private function tv(Client $client): TvDevice
    {
        $unit = Unit::create(['client_id' => $client->id, 'name' => 'Loja Centro', 'active' => true]);
        $point = Point::create(['client_id' => $client->id, 'unit_id' => $unit->id, 'name' => 'Hortifrúti', 'orientation' => 'horizontal', 'active' => true]);

        return TvDevice::create(['client_id' => $client->id, 'point_id' => $point->id, 'name' => 'TV Hortifrúti', 'orientation' => 'horizontal', 'status' => 'inventory', 'active' => true]);
    }

    private function user(string $name, string $role, ?Client $client = null): User
    {
        return User::create([
            'name' => $name, 'email' => $name.'@example.test', 'password' => 'test-secret-123456',
            'role_id' => Role::where('code', $role)->value('id'), 'client_id' => $client?->id,
        ])->fresh();
    }

    private function enter(User $user): static
    {
        Auth::forgetGuards();

        return $this->actingAs($user, 'web')->withSession(['auth_version' => $user->auth_version])->withHeader('Origin', 'http://localhost');
    }
}
