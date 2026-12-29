<?php

namespace App\Jobs;

use App\Models\MediaExport;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

class GenerateMediaExportJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public int $exportId) {}

    public function handle(): void
    {
        $export = MediaExport::with('items.asset.objects')->findOrFail($this->exportId);
        $export->forceFill(['status' => 'processing', 'error' => null])->save();
        $diskName = (string) config('indoor.media.disk', 'local');
        $disk = Storage::disk($diskName);
        $temp = tempnam(sys_get_temp_dir(), 'tv-indoor-zip-');
        $zip = new ZipArchive;
        $open = $zip->open($temp, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        if ($open !== true) {
            $export->forceFill(['status' => 'failed', 'error' => 'Não foi possível criar o pacote ZIP.'])->save();

            return;
        }
        $manifest = [];
        foreach ($export->items as $item) {
            $asset = $item->asset;
            $object = $asset?->objects->where('status', 'active')->whereIn('kind', ['processed', 'original'])->sortBy(fn ($object) => $object->kind === 'processed' ? 0 : 1)->first();
            if (! $object || ! Storage::disk($object->disk)->exists($object->storage_key)) {
                $item->forceFill(['status' => 'failed', 'error' => 'Objeto não encontrado no storage.'])->save();
                continue;
            }
            $name = Str::slug($asset->title).'-'.$asset->id.'.'.$asset->extension;
            $zip->addFromString($name, Storage::disk($object->disk)->get($object->storage_key));
            $item->forceFill(['status' => 'ready', 'bytes' => $object->bytes, 'error' => null])->save();
            $manifest[] = ['media_id' => $asset->id, 'title' => $asset->title, 'bytes' => $object->bytes, 'checksum_sha256' => $asset->checksum_sha256, 'file' => $name];
        }
        $zip->addFromString('manifest.json', json_encode(['generated_at' => now()->toISOString(), 'items' => $manifest], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        $zip->close();
        $key = 'media-exports/'.now()->format('Y/m/d').'/'.Str::uuid().'.zip';
        $contents = file_get_contents($temp);
        $disk->put($key, $contents);
        @unlink($temp);
        $status = $export->items()->where('status', 'failed')->exists() ? 'partial' : 'ready';
        $export->forceFill(['status' => $status, 'disk' => $diskName, 'storage_key' => $key, 'bytes' => strlen($contents), 'expires_at' => now()->addMinutes((int) config('indoor.media.zip_expiration_minutes', 60)), 'manifest' => $manifest])->save();
    }
}
