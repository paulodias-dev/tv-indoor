<?php

namespace App\Services;

use App\Jobs\GenerateMediaExportJob;
use App\Models\MediaExport;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

final class MediaExportService
{
    public function __construct(private MediaService $media) {}

    public function create(User $actor, array $mediaIds): MediaExport
    {
        $assets = $this->media->visible($actor)->whereIn('media_assets.id', $mediaIds)->whereIn('status', ['ready', 'archived'])->get();
        abort_if($assets->count() !== count(array_unique(array_map('intval', $mediaIds))), 404, 'Uma ou mais mídias não estão disponíveis para esta conta.');
        $clientIds = $assets->pluck('client_id')->filter()->unique();
        $export = DB::transaction(function () use ($actor, $assets, $clientIds): MediaExport {
            $export = MediaExport::create(['user_id' => $actor->id, 'client_id' => $actor->client_id ?? ($clientIds->count() === 1 ? $clientIds->first() : null), 'status' => 'queued']);
            foreach ($assets as $asset) {
                $export->items()->create(['media_asset_id' => $asset->id]);
            }
            Audit::record('media.export.create', $actor, $export->client_id, 'media_export', $export->id, ['items' => $assets->count()]);

            return $export;
        });
        GenerateMediaExportJob::dispatch($export->id);

        return $export->fresh('items');
    }

    public function find(User $actor, int $id): MediaExport
    {
        $export = MediaExport::with('items.asset.objects')->findOrFail($id);
        abort_unless($actor->is_super_admin || $export->user_id === $actor->id || ($actor->client_id !== null && $export->client_id === $actor->client_id), 404);

        return $export;
    }

    public function confirm(User $actor, MediaExport $export): MediaExport
    {
        abort_unless($actor->is_super_admin || $export->user_id === $actor->id || ($actor->client_id !== null && $export->client_id === $actor->client_id), 404);
        abort_unless(in_array($export->status, ['ready', 'partial'], true), 409, 'O pacote ainda não está disponível.');
        $export->forceFill(['confirmed_by' => $actor->id, 'confirmed_at' => now()])->save();
        Audit::record('media.export.confirm_backup', $actor, $export->client_id, 'media_export', $export->id);

        return $export->fresh('items');
    }

    public function downloadUrl(MediaExport $export): string
    {
        abort_unless($export->status === 'ready' || $export->status === 'partial', 409, 'O pacote ainda não está disponível.');
        abort_if($export->expires_at?->isPast(), 410, 'O pacote expirou; gere um novo backup.');

        return URL::temporarySignedRoute('media.export.download', now()->addMinutes(10), ['id' => $export->id]);
    }

    public function download(MediaExport $export)
    {
        abort_if($export->expires_at?->isPast(), 410, 'O pacote expirou; gere um novo backup.');
        abort_unless($export->disk && $export->storage_key && Storage::disk($export->disk)->exists($export->storage_key), 404);

        return Storage::disk($export->disk)->download($export->storage_key, 'backup-tv-indoor-'.$export->id.'.zip', ['Content-Type' => 'application/zip', 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function present(MediaExport $export): array
    {
        $export->loadMissing('items');

        return [
            'id' => $export->id, 'client_id' => $export->client_id, 'status' => $export->status, 'bytes' => $export->bytes,
            'items' => $export->items->count(), 'manifest' => $export->manifest ?? [], 'expires_at' => $export->expires_at?->toISOString(),
            'confirmed_at' => $export->confirmed_at?->toISOString(), 'download_url' => in_array($export->status, ['ready', 'partial'], true) ? $this->downloadUrl($export) : null,
            'error' => $export->error,
        ];
    }
}
