<?php

namespace App\Http\Controllers;

use App\Models\Branding;
use App\Models\Client;
use App\Services\Access;
use App\Services\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

final class BrandingController extends Controller
{
    public function __construct(private Access $access) {}

    public function matrix(Request $request)
    {
        $this->access->require($request->user(), 'brand.global.manage');

        return response()->json($this->present($this->record(null)));
    }

    public function updateMatrix(Request $request)
    {
        $actor = $request->user();
        $this->access->require($actor, 'brand.global.manage');

        return response()->json($this->save($request, $actor, null));
    }

    public function uploadMatrix(Request $request)
    {
        $actor = $request->user();
        $this->access->require($actor, 'brand.global.manage');

        return response()->json($this->upload($request, $actor, null));
    }

    public function matrixAsset(Request $request, string $asset)
    {
        $this->access->require($request->user(), 'brand.global.manage');

        return $this->asset($this->record(null), $asset);
    }

    public function client(Request $request, int $clientId)
    {
        $this->authorizeClient($request->user(), $clientId);

        return response()->json($this->present($this->record($clientId)));
    }

    public function updateClient(Request $request, int $clientId)
    {
        $actor = $request->user();
        $this->authorizeClient($actor, $clientId);

        return response()->json($this->save($request, $actor, $clientId));
    }

    public function uploadClient(Request $request, int $clientId)
    {
        $actor = $request->user();
        $this->authorizeClient($actor, $clientId);

        return response()->json($this->upload($request, $actor, $clientId));
    }

    public function clientAsset(Request $request, int $clientId, string $asset)
    {
        $this->authorizeClient($request->user(), $clientId);

        return $this->asset($this->record($clientId), $asset);
    }

    private function authorizeClient($actor, int $clientId): Client
    {
        abort_unless($this->access->can($actor, 'brand.client.manage') || $this->access->can($actor, 'brand.global.manage'), 403);

        return $this->access->client($actor, $clientId);
    }

    private function record(?int $clientId): Branding
    {
        $client = $clientId ? Client::findOrFail($clientId) : null;
        $key = $clientId ? 'client:'.$clientId : 'matrix';

        return Branding::firstOrCreate(
            ['scope_key' => $key],
            ['scope' => $clientId ? 'client' : 'matrix', 'client_id' => $clientId, 'display_name' => $client?->name ?? 'TV Indoor']
        );
    }

    private function save(Request $request, $actor, ?int $clientId): array
    {
        $data = $request->validate([
            'display_name' => 'sometimes|nullable|string|max:180',
            'primary_color' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'secondary_color' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'accent_color' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'font_color' => ['sometimes', 'regex:/^#[0-9A-Fa-f]{6}$/'],
        ]);
        $branding = $this->record($clientId);
        $branding->fill([...$data, 'updated_by' => $actor->id])->save();
        Audit::record('branding.update', $actor, $clientId, 'branding', $branding->id, ['fields' => array_keys($data)]);

        return $this->present($branding->fresh());
    }

    private function upload(Request $request, $actor, ?int $clientId): array
    {
        $data = $request->validate([
            'asset_type' => 'required|in:logo,background',
            'asset' => 'required|file|mimes:jpeg,jpg,png,webp|max:20480|dimensions:min_width=64,min_height=64,max_width=8192,max_height=8192',
        ]);
        $branding = $this->record($clientId);
        $image = (new ImageManager(new Driver))->read($data['asset']->getRealPath());
        $image = $data['asset_type'] === 'logo' ? $image->cover(512, 512) : $image->cover(1920, 1080);
        $path = 'branding/'.($clientId ? 'clients/'.$clientId : 'matrix').'/'.Str::uuid().'-'.$data['asset_type'].'.jpg';
        $disk = Storage::disk('local');
        abort_unless($disk->put($path, (string) $image->toJpeg(quality: 84, strip: true)), 503);
        $column = $data['asset_type'].'_path';
        $old = $branding->{$column};
        $branding->forceFill([$column => $path, 'updated_by' => $actor->id])->save();
        if ($old) {
            $disk->delete($old);
        }
        Audit::record('branding.asset', $actor, $clientId, 'branding', $branding->id, ['asset_type' => $data['asset_type']]);

        return $this->present($branding->fresh());
    }

    private function asset(Branding $branding, string $asset)
    {
        abort_unless(in_array($asset, ['logo', 'background'], true), 404);
        $path = $branding->{$asset.'_path'};
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, $asset.'.jpg', ['Cache-Control' => 'private, no-store', 'Content-Type' => 'image/jpeg', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function present(Branding $branding): array
    {
        return [
            'id' => $branding->id, 'scope' => $branding->scope, 'client_id' => $branding->client_id,
            'display_name' => $branding->display_name, 'primary_color' => $branding->primary_color,
            'secondary_color' => $branding->secondary_color, 'accent_color' => $branding->accent_color,
            'font_color' => $branding->font_color,
            'logo_url' => $branding->logo_path ? ($branding->client_id ? '/api/v1/clients/'.$branding->client_id.'/branding/assets/logo' : '/api/v1/branding/matrix/assets/logo') : null,
            'background_url' => $branding->background_path ? ($branding->client_id ? '/api/v1/clients/'.$branding->client_id.'/branding/assets/background' : '/api/v1/branding/matrix/assets/background') : null,
            'updated_at' => $branding->updated_at?->toISOString(),
        ];
    }
}
