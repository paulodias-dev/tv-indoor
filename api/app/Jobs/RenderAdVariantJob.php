<?php

namespace App\Jobs;

use App\Models\AdVariant;
use App\Models\MediaAsset;
use App\Models\MediaObject;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

class RenderAdVariantJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public function __construct(public int $variantId) {}

    public function handle(): void
    {
        $variant = AdVariant::with(['advertisement', 'media.objects', 'audio.objects'])->findOrFail($this->variantId);
        if (! $variant->media?->isReady() || ! $variant->audio?->isReady()) {
            $variant->forceFill(['status' => 'failed', 'error_message' => 'Mídia base ou áudio não está pronto.'])->save();

            return;
        }
        $finder = new ExecutableFinder;
        $ffmpeg = $finder->find((string) config('indoor.media.ffmpeg_binary', 'ffmpeg'));
        if (! $ffmpeg) {
            $variant->forceFill(['status' => 'failed', 'error_message' => 'FFmpeg não está disponível no worker.'])->save();

            return;
        }
        $visual = $variant->media->objects->where('status', 'active')->whereIn('kind', ['processed', 'original'])->sortBy(fn ($object) => $object->kind === 'processed' ? 0 : 1)->first();
        $audio = $variant->audio->objects->where('status', 'active')->whereIn('kind', ['processed', 'original'])->sortBy(fn ($object) => $object->kind === 'processed' ? 0 : 1)->first();
        if (! $visual || ! $audio) {
            $variant->forceFill(['status' => 'failed', 'error_message' => 'Objeto processado não encontrado.'])->save();

            return;
        }
        $visualDisk = Storage::disk($visual->disk);
        $audioDisk = Storage::disk($audio->disk);
        $visualPath = tempnam(sys_get_temp_dir(), 'tv-indoor-visual-');
        $audioPath = tempnam(sys_get_temp_dir(), 'tv-indoor-audio-');
        $outputPath = tempnam(sys_get_temp_dir(), 'tv-indoor-render-').'.mp4';
        file_put_contents($visualPath, $visualDisk->get($visual->storage_key));
        file_put_contents($audioPath, $audioDisk->get($audio->storage_key));
        $duration = (int) ($variant->duration_seconds ?: $variant->advertisement->duration_seconds);
        $volume = max(0, min(100, (int) $variant->volume_percent)) / 100;
        $args = [$ffmpeg, '-y', '-loop', '1', '-i', $visualPath, '-stream_loop', '-1', '-i', $audioPath, '-t', (string) $duration,
            '-vf', "scale=w='min(1920,iw)':h='min(1080,ih)':force_original_aspect_ratio=decrease,pad=ceil(iw/2)*2:ceil(ih/2)*2",
            '-map', '0:v:0', '-map', '1:a:0', '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-b:a', '128k', '-af', 'volume='.$volume, '-movflags', '+faststart', $outputPath];
        try {
            $process = new Process($args);
            $process->setTimeout(600);
            $process->mustRun();
            $contents = file_get_contents($outputPath);
            $diskName = (string) config('indoor.media.disk', 'local');
            $disk = Storage::disk($diskName);
            $key = 'media/'.($variant->advertisement->client_id ? 'clients/'.$variant->advertisement->client_id : 'matrix').'/renders/'.Str::uuid().'.mp4';
            abort_unless($disk->put($key, $contents), 503, 'Não foi possível armazenar a variante renderizada.');
            $rendered = MediaAsset::create([
                'client_id' => $variant->advertisement->client_id, 'scope' => $variant->advertisement->client_id ? 'client' : 'matrix',
                'title' => $variant->advertisement->title.' — '.$variant->orientation, 'media_type' => 'video', 'status' => 'ready', 'orientation' => $variant->orientation,
                'mime_type' => 'video/mp4', 'extension' => 'mp4', 'original_bytes' => strlen($contents), 'duration_seconds' => $duration,
                'storage_key' => $key, 'checksum_sha256' => hash('sha256', $contents), 'processed_at' => now(),
            ]);
            MediaObject::create(['media_asset_id' => $rendered->id, 'kind' => 'processed', 'disk' => $diskName, 'storage_key' => $key, 'bytes' => strlen($contents), 'checksum_sha256' => $rendered->checksum_sha256]);
            $variant->forceFill(['rendered_media_id' => $rendered->id, 'status' => 'ready', 'error_message' => null])->save();
        } catch (\Throwable $exception) {
            $variant->forceFill(['status' => 'failed', 'error_message' => Str::limit($exception->getMessage(), 500)])->save();
        } finally {
            @unlink($visualPath);
            @unlink($audioPath);
            @unlink($outputPath);
        }
    }
}
