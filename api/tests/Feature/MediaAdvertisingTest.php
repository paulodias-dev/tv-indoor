<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\MediaAsset;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class MediaAdvertisingTest extends TestCase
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
        Storage::fake('local');
        config(['indoor.media.disk' => 'local']);
        $this->a = Client::create(['name' => 'Mercado A']);
        $this->b = Client::create(['name' => 'Mercado B']);
        $this->admin = $this->user('admin-midias', 'super-admin');
        $this->admin->forceFill(['is_super_admin' => true])->save();
        $this->clientUser = $this->user('cliente-midias-a', 'client-admin', $this->a);
    }

    public function test_media_is_processed_private_scoped_and_can_be_archived_restored_and_deleted(): void
    {
        $this->enter($this->admin);
        $response = $this->post('/api/v1/media', [
            'client_id' => $this->a->id,
            'title' => 'Oferta hortifrúti',
            'file' => UploadedFile::fake()->image('oferta.png', 800, 600),
        ])->assertCreated();
        $media = $response->json();
        $this->assertSame('ready', $media['status']);
        $this->assertSame('horizontal', $media['orientation']);
        $this->assertGreaterThan(0, $media['storage_bytes']);
        $this->assertStringContainsString('/api/v1/media/'.$media['id'].'/download', $media['download_url']);
        $this->get($media['download_url'])->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->enter($this->clientUser)->getJson('/api/v1/media')->assertOk()->assertJsonCount(1, 'data');
        $other = $this->user('cliente-midias-b', 'client-admin', $this->b);
        $this->enter($other)->getJson('/api/v1/media/'.$media['id'])->assertNotFound();

        $this->enter($this->admin)->postJson('/api/v1/media/'.$media['id'].'/archive')->assertOk()->assertJsonPath('status', 'archived');
        $this->postJson('/api/v1/media/'.$media['id'].'/restore')->assertOk()->assertJsonPath('status', 'ready');
        $this->deleteJson('/api/v1/media/'.$media['id'], ['confirm' => true, 'motive' => 'Arquivo enviado por engano'])->assertOk()->assertJsonPath('deleted_objects', 3);
        $this->assertSoftDeleted('media_assets', ['id' => $media['id']]);
        $this->assertDatabaseHas('media_deletion_logs', ['media_asset_id' => $media['id'], 'motive' => 'Arquivo enviado por engano']);
    }

    public function test_publicity_requires_preview_ready_media_and_manifest_is_segmented_with_fallback(): void
    {
        $this->enter($this->admin);
        $unit = $this->postJson('/api/v1/clients/'.$this->a->id.'/units', ['name' => 'Loja Centro'])->assertCreated()->json();
        $point = $this->postJson('/api/v1/clients/'.$this->a->id.'/points', ['unit_id' => $unit['id'], 'name' => 'Hortifrúti', 'kind' => 'setor', 'orientation' => 'horizontal'])->assertCreated()->json();
        $tv = $this->postJson('/api/v1/clients/'.$this->a->id.'/tv-devices', ['point_id' => $point['id'], 'name' => 'TV Hortifrúti'])->assertCreated()->json();
        $image = $this->upload($this->a->id, 'Hortifrúti', UploadedFile::fake()->image('hortifruti.png', 1920, 1080));

        $ad = $this->postJson('/api/v1/advertisements', ['client_id' => $this->a->id, 'title' => 'Oferta de frutas', 'category' => 'hortifrúti', 'duration_seconds' => 60])->assertCreated()->json();
        $this->postJson('/api/v1/advertisements/'.$ad['id'].'/variants', ['orientation' => 'horizontal', 'media_id' => $image['id']])->assertCreated()->assertJsonPath('status', 'ready');
        $this->putJson('/api/v1/advertisements/'.$ad['id'].'/targets', ['targets' => [['unit_id' => $unit['id'], 'point_id' => $point['id'], 'tv_device_id' => $tv['id']]]])->assertOk();
        $this->postJson('/api/v1/advertisements/'.$ad['id'].'/preview')->assertOk();
        $this->postJson('/api/v1/advertisements/'.$ad['id'].'/publish')->assertOk()->assertJsonPath('status', 'active');
        $this->getJson('/api/v1/clients/'.$this->a->id.'/content-manifest?orientation=horizontal&unit_id='.$unit['id'].'&point_id='.$point['id'].'&tv_device_id='.$tv['id'])
            ->assertOk()->assertJsonPath('fallback', false)->assertJsonPath('items.0.title', 'Oferta de frutas');

        $this->enter($this->admin);
        $fallbackMedia = $this->upload(null, 'Institucional', UploadedFile::fake()->image('institucional.png', 1920, 1080));
        $fallback = $this->postJson('/api/v1/advertisements', ['title' => 'Mensagem institucional', 'is_fallback' => true, 'duration_seconds' => 60])->assertCreated()->json();
        $this->postJson('/api/v1/advertisements/'.$fallback['id'].'/variants', ['orientation' => 'horizontal', 'media_id' => $fallbackMedia['id']])->assertCreated();
        $this->postJson('/api/v1/advertisements/'.$fallback['id'].'/preview')->assertOk();
        $this->postJson('/api/v1/advertisements/'.$fallback['id'].'/publish')->assertOk();
        $this->getJson('/api/v1/clients/'.$this->b->id.'/content-manifest?orientation=horizontal')->assertOk()->assertJsonPath('fallback', true)->assertJsonPath('items.0.title', 'Mensagem institucional');
    }

    public function test_backup_export_requires_scope_and_human_confirmation(): void
    {
        $this->enter($this->admin);
        $media = $this->upload($this->a->id, 'Backup', UploadedFile::fake()->image('backup.png', 640, 360));
        $export = $this->postJson('/api/v1/media-exports', ['media_ids' => [$media['id']]])->assertAccepted()->json();
        $this->assertSame('ready', $export['status']);
        $this->assertNotNull($export['download_url']);
        $confirmed = $this->postJson('/api/v1/media-exports/'.$export['id'].'/confirm-backup')->assertOk()->json();
        $this->assertIsString($confirmed['confirmed_at']);
        $this->get($export['download_url'])->assertOk()->assertHeader('Content-Type', 'application/zip');
    }

    public function test_media_extension_is_derived_from_server_mime_not_client_filename(): void
    {
        $this->enter($this->admin);
        $media = $this->post('/api/v1/media', [
            'client_id' => $this->a->id,
            'title' => 'Arquivo com nome não confiável',
            'file' => UploadedFile::fake()->image('payload.php', 320, 240),
        ])->assertCreated()->json();

        $asset = MediaAsset::findOrFail($media['id']);
        $this->assertSame('png', $asset->extension);
        $this->assertStringEndsWith('/original.png', $asset->storage_key);
        $this->assertStringNotContainsString('.php', $asset->storage_key);
    }

    private function upload(?int $clientId, string $title, UploadedFile $file): array
    {
        $payload = ['title' => $title, 'file' => $file];
        if ($clientId !== null) {
            $payload['client_id'] = $clientId;
        }

        return $this->post('/api/v1/media', $payload)->assertCreated()->json();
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
