<?php

namespace App\Services;

use App\Jobs\ProcessMediaJob;
use App\Models\AdVariant;
use App\Models\Advertisement;
use App\Models\Client;
use App\Models\MediaAsset;
use App\Models\MediaJob;
use App\Models\MediaObject;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

final class MediaService
{
    private const MIME_TYPES = [
        'image/jpeg' => 'image', 'image/png' => 'image', 'image/webp' => 'image',
        'video/mp4' => 'video', 'video/webm' => 'video',
        'audio/mpeg' => 'audio', 'audio/mp4' => 'audio', 'audio/wav' => 'audio',
        'audio/x-wav' => 'audio', 'audio/ogg' => 'audio', 'audio/webm' => 'audio',
    ];

    private const MIME_EXTENSIONS = [
        'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp',
        'video/mp4' => 'mp4', 'video/webm' => 'webm',
        'audio/mpeg' => 'mp3', 'audio/mp4' => 'm4a', 'audio/wav' => 'wav',
        'audio/x-wav' => 'wav', 'audio/ogg' => 'ogg', 'audio/webm' => 'weba',
    ];

    public function __construct(private Access $access, private Entitlement $entitlement) {}

    public function visible(User $actor): Builder
    {
        $query = MediaAsset::query();
        if ($actor->client_id !== null) {
            return $query->where('client_id', $actor->client_id);
        }
        if ($actor->is_super_admin) {
            return $query;
        }

        $query->where(function ($scope) use ($actor): void {
            $scope->whereIn('client_id', $this->access->clients($actor)->select('clients.id'));
            if ($this->access->can($actor, 'fallback.manage')) {
                $scope->orWhereNull('client_id');
            }
        });

        return $query;
    }

    public function find(User $actor, int $id): MediaAsset
    {
        return $this->visible($actor)->with('objects')->findOrFail($id);
    }

    public function upload(User $actor, ?int $clientId, string $title, UploadedFile $file): MediaAsset
    {
        $clientId = $this->normalizeScope($actor, $clientId);
        $mime = strtolower((string) $file->getMimeType());
        $type = $this->typeFor($mime);
        abort_unless($type !== null, 422, 'Formato de mídia não permitido.');

        $bytes = $file->getSize();
        abort_unless(is_int($bytes) && $bytes > 0, 422, 'Arquivo vazio ou tamanho indisponível.');
        $limit = $this->limitBytes($type);
        abort_if($bytes > $limit, 422, 'A mídia excede o limite configurado para este tipo.');

        $extension = self::MIME_EXTENSIONS[$mime];
        $diskName = (string) config('indoor.media.disk', 'local');
        $disk = Storage::disk($diskName);
        $folder = 'media/'.($clientId ? 'clients/'.$clientId : 'matrix').'/'.Str::uuid();
        $key = $folder.'/original.'.$extension;
        abort_unless($disk->putFileAs($folder, $file, 'original.'.$extension), 503, 'Não foi possível armazenar a mídia.');

        try {
            $asset = DB::transaction(function () use ($actor, $clientId, $title, $file, $mime, $type, $bytes, $extension, $diskName, $key): MediaAsset {
                if ($clientId !== null) {
                    $this->entitlement->assertCanUpload(Client::findOrFail($clientId), $bytes);
                }
                $asset = MediaAsset::create([
                    'client_id' => $clientId,
                    'scope' => $clientId ? 'client' : 'matrix',
                    'title' => trim($title),
                    'media_type' => $type,
                    'status' => $type === 'image' ? 'processing' : 'processing',
                    'orientation' => 'unknown',
                    'mime_type' => $mime,
                    'extension' => $extension,
                    'original_bytes' => $bytes,
                    'checksum_sha256' => hash_file('sha256', $file->getRealPath()),
                    'storage_key' => $key,
                ]);
                MediaObject::create([
                    'media_asset_id' => $asset->id, 'kind' => 'original', 'disk' => $diskName,
                    'storage_key' => $key, 'bytes' => $bytes, 'checksum_sha256' => $asset->checksum_sha256,
                ]);
                Audit::record('media.upload', $actor, $clientId, 'media_asset', $asset->id, ['media_type' => $type, 'bytes' => $bytes]);

                return $asset;
            });
        } catch (\Throwable $exception) {
            $disk->delete($key);
            throw $exception;
        }

        if ($type === 'image') {
            $this->process($asset->id);
        } else {
            $job = MediaJob::create(['media_asset_id' => $asset->id, 'job_type' => 'process', 'idempotency_key' => 'process:'.$asset->id, 'payload' => ['source' => $key]]);
            ProcessMediaJob::dispatch($asset->id, $job->id);
        }

        return $asset->fresh('objects');
    }

    public function process(int $assetId, ?int $jobId = null): void
    {
        $asset = MediaAsset::with('objects')->findOrFail($assetId);
        $job = $jobId ? MediaJob::find($jobId) : null;
        $job?->forceFill(['status' => 'processing', 'attempts' => $job->attempts + 1, 'started_at' => now()])->save();

        try {
            if ($asset->media_type === 'image') {
                $this->processImage($asset);
            } else {
                $this->processWithFfmpeg($asset);
            }
            $job?->forceFill(['status' => 'succeeded', 'finished_at' => now(), 'error' => null])->save();
        } catch (\Throwable $exception) {
            $asset->forceFill(['status' => 'failed', 'error_code' => $exception instanceof \RuntimeException ? 'PROCESSING_FAILED' : 'PROCESSING_ERROR', 'error_message' => Str::limit($exception->getMessage(), 500)])->save();
            $job?->forceFill(['status' => 'failed', 'finished_at' => now(), 'error' => Str::limit($exception->getMessage(), 500)])->save();
        }
    }

    public function archive(User $actor, MediaAsset $asset): MediaAsset
    {
        $this->assertVisible($actor, $asset);
        $asset->forceFill(['status' => 'archived', 'archived_at' => now()])->save();
        AdVariant::where(fn ($q) => $q->where('media_asset_id', $asset->id)->orWhere('audio_asset_id', $asset->id)->orWhere('rendered_media_id', $asset->id))->update(['status' => 'draft', 'error_message' => 'Mídia arquivada.']);
        Advertisement::whereHas('variants', fn ($q) => $q->where(function ($refs) use ($asset): void {
            $refs->where('media_asset_id', $asset->id)->orWhere('audio_asset_id', $asset->id)->orWhere('rendered_media_id', $asset->id);
        }))->update(['status' => 'draft', 'previewed_at' => null, 'updated_by' => $actor->id]);
        app(ManifestService::class)->bump($asset->client_id);
        Audit::record('media.archive', $actor, $asset->client_id, 'media_asset', $asset->id);

        return $asset->fresh('objects');
    }

    public function restore(User $actor, MediaAsset $asset): MediaAsset
    {
        $this->assertVisible($actor, $asset);
        abort_if($asset->trashed(), 409, 'Mídia excluída definitivamente não pode ser restaurada.');
        abort_unless($asset->status === 'archived', 409, 'A mídia não está arquivada.');
        $asset->forceFill(['status' => 'ready', 'archived_at' => null])->save();
        Audit::record('media.restore', $actor, $asset->client_id, 'media_asset', $asset->id);

        return $asset->fresh('objects');
    }

    public function permanentlyDelete(User $actor, MediaAsset $asset, string $motive): array
    {
        $this->assertVisible($actor, $asset);
        $objects = $asset->objects()->where('status', 'active')->get();
        $links = [
            'variants' => AdVariant::where(fn ($q) => $q->where('media_asset_id', $asset->id)->orWhere('audio_asset_id', $asset->id)->orWhere('rendered_media_id', $asset->id))->pluck('advertisement_id')->values()->all(),
        ];
        $result = ['deleted_objects' => 0, 'missing_objects' => 0, 'links_removed' => count($links['variants'])];

        DB::transaction(function () use ($actor, $asset, $objects, $links, $motive, &$result): void {
            AdVariant::where(fn ($q) => $q->where('media_asset_id', $asset->id)->orWhere('audio_asset_id', $asset->id)->orWhere('rendered_media_id', $asset->id))
                ->update(['media_asset_id' => DB::raw('CASE WHEN media_asset_id = '.$asset->id.' THEN NULL ELSE media_asset_id END'), 'audio_asset_id' => DB::raw('CASE WHEN audio_asset_id = '.$asset->id.' THEN NULL ELSE audio_asset_id END'), 'rendered_media_id' => DB::raw('CASE WHEN rendered_media_id = '.$asset->id.' THEN NULL ELSE rendered_media_id END'), 'status' => 'failed', 'error_message' => 'Mídia excluída definitivamente.']);
            Advertisement::whereIn('id', $links['variants'])->update(['status' => 'draft', 'previewed_at' => null, 'version' => DB::raw('version + 1'), 'updated_by' => $actor->id]);
            DB::table('media_deletion_logs')->insert([
                'media_asset_id' => $asset->id, 'client_id' => $asset->client_id, 'actor_id' => $actor->id, 'title' => $asset->title,
                'bytes_before' => $objects->sum('bytes'), 'motive' => trim($motive), 'links' => json_encode($links), 'result' => json_encode($result), 'created_at' => now(),
            ]);
            $asset->forceFill(['status' => 'deleting'])->save();
        });

        foreach ($objects as $object) {
            $disk = Storage::disk($object->disk);
            if ($disk->exists($object->storage_key)) {
                $disk->delete($object->storage_key);
                $result['deleted_objects']++;
            } else {
                $result['missing_objects']++;
            }
            $object->forceFill(['status' => 'deleted', 'deleted_at' => now()])->save();
        }
        $asset->forceFill(['status' => 'deleted'])->delete();
        app(ManifestService::class)->bump($asset->client_id);
        Audit::record('media.delete_permanently', $actor, $asset->client_id, 'media_asset', $asset->id, ['motive_length' => strlen(trim($motive)), ...$result]);

        return $result;
    }

    public function downloadUrl(MediaAsset $asset, ?int $tvDeviceId = null): string
    {
        if ($tvDeviceId !== null) {
            return URL::temporarySignedRoute('player.media.download', now()->addMinutes((int) config('indoor.advertising.manifest_url_minutes', 10)), ['id' => $asset->id, 'device_id' => $tvDeviceId]);
        }

        return URL::temporarySignedRoute('media.download', now()->addMinutes(10), ['id' => $asset->id]);
    }

    public function download(MediaAsset $asset)
    {
        $object = $asset->objects()->where('status', 'active')->whereIn('kind', ['processed', 'original'])->orderByRaw("CASE WHEN kind = 'processed' THEN 0 ELSE 1 END")->firstOrFail();
        abort_unless(Storage::disk($object->disk)->exists($object->storage_key), 404);

        return Storage::disk($object->disk)->download($object->storage_key, Str::slug($asset->title).'.'.$asset->extension, ['Content-Type' => $asset->mime_type, 'Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function summary(User $actor): array
    {
        $ids = $this->visible($actor)->select('media_assets.id');
        $query = MediaObject::query()->where('status', 'active')->whereIn('media_asset_id', $ids);
        $byClient = (clone $query)->join('media_assets', 'media_assets.id', '=', 'media_objects.media_asset_id')->selectRaw('media_assets.client_id, SUM(media_objects.bytes) as bytes')->groupBy('media_assets.client_id')->get()->map(fn ($row) => ['client_id' => $row->client_id, 'bytes' => (int) $row->bytes])->values();

        return ['bytes' => (int) $query->sum('bytes'), 'objects' => (int) $query->count(), 'measured_at' => now()->toISOString(), 'by_client' => $byClient];
    }

    public function reconcile(User $actor, bool $apply = false): array
    {
        abort_unless($this->access->can($actor, 'storage.global.view') || $this->access->can($actor, 'retention.manage'), 403);
        $objects = MediaObject::with('asset')->where('status', 'active')->get();
        $missing = [];
        foreach ($objects as $object) {
            if (! Storage::disk($object->disk)->exists($object->storage_key)) {
                $missing[] = ['object_id' => $object->id, 'media_id' => $object->media_asset_id, 'key' => $object->storage_key];
                if ($apply) {
                    $object->forceFill(['status' => 'failed', 'deleted_at' => now()])->save();
                    $object->asset?->forceFill(['status' => 'failed', 'error_code' => 'OBJECT_MISSING', 'error_message' => 'Objeto não encontrado no storage.'])->save();
                }
            }
        }
        $known = $objects->pluck('storage_key')->all();
        $orphans = [];
        try {
            $disk = Storage::disk((string) config('indoor.media.disk', 'local'));
            foreach ($disk->allFiles('media') as $key) {
                if (! in_array($key, $known, true)) {
                    $orphans[] = ['key' => $key, 'kind' => str_contains($key, '/tmp/') ? 'temporary' : 'orphan'];
                }
            }
        } catch (\Throwable) {
            // Falha de listagem não autoriza apagar nada; o gate fica visível para a operação.
        }

        return ['dry_run' => ! $apply, 'missing' => $missing, 'orphans' => $orphans, 'count' => count($missing) + count($orphans), 'checked_at' => now()->toISOString()];
    }

    public function present(MediaAsset $asset): array
    {
        $asset->loadMissing('objects');

        return [
            'id' => $asset->id, 'client_id' => $asset->client_id, 'scope' => $asset->scope, 'title' => $asset->title,
            'media_type' => $asset->media_type, 'status' => $asset->status, 'orientation' => $asset->orientation,
            'mime_type' => $asset->mime_type, 'extension' => $asset->extension, 'original_bytes' => $asset->original_bytes,
            'storage_bytes' => (int) $asset->objects->where('status', 'active')->sum('bytes'), 'duration_seconds' => $asset->duration_seconds,
            'width' => $asset->width, 'height' => $asset->height, 'checksum_sha256' => $asset->checksum_sha256,
            'last_played_at' => $asset->last_played_at?->toISOString(), 'created_at' => $asset->created_at?->toISOString(),
            'processed_at' => $asset->processed_at?->toISOString(), 'error_code' => $asset->error_code,
            'error_message' => $asset->error_message, 'download_url' => $asset->isReady() ? $this->downloadUrl($asset) : null,
        ];
    }

    private function processImage(MediaAsset $asset): void
    {
        $object = $asset->objects()->where('kind', 'original')->where('status', 'active')->firstOrFail();
        $disk = Storage::disk($object->disk);
        $image = (new ImageManager(new Driver))->read($disk->get($object->storage_key));
        $width = $image->width();
        $height = $image->height();
        $orientation = $width === $height ? 'square' : ($width > $height ? 'horizontal' : 'vertical');
        $processed = (string) $image->toJpeg(quality: 85, strip: true);
        $processedKey = Str::beforeLast($object->storage_key, '.').'-processed.jpg';
        $this->replaceObject($asset, 'processed', $object->disk, $processedKey, $processed);
        $thumb = clone $image;
        $thumb->scaleDown(width: 480, height: 480);
        $thumbBytes = (string) $thumb->toJpeg(quality: 78, strip: true);
        $this->replaceObject($asset, 'thumbnail', $object->disk, Str::beforeLast($object->storage_key, '.').'-thumb.jpg', $thumbBytes);
        $asset->forceFill(['status' => 'ready', 'orientation' => $orientation, 'width' => $width, 'height' => $height, 'processed_at' => now(), 'error_code' => null, 'error_message' => null])->save();
    }

    private function processWithFfmpeg(MediaAsset $asset): void
    {
        $finder = new ExecutableFinder;
        $ffmpeg = $finder->find((string) config('indoor.media.ffmpeg_binary', 'ffmpeg'));
        $ffprobe = $finder->find((string) config('indoor.media.ffprobe_binary', 'ffprobe'));
        if (! $ffmpeg || ! $ffprobe) {
            throw new \RuntimeException('FFmpeg/FFprobe não estão disponíveis no worker.');
        }
        $original = $asset->objects()->where('kind', 'original')->where('status', 'active')->firstOrFail();
        $disk = Storage::disk($original->disk);
        $input = tempnam(sys_get_temp_dir(), 'tv-indoor-in-');
        $output = tempnam(sys_get_temp_dir(), 'tv-indoor-out-');
        file_put_contents($input, $disk->get($original->storage_key));
        $probe = new Process([$ffprobe, '-v', 'error', '-show_entries', 'format=duration:stream=width,height', '-of', 'json', $input]);
        $probe->mustRun();
        $metadata = json_decode($probe->getOutput(), true) ?: [];
        $duration = isset($metadata['format']['duration']) ? (int) ceil((float) $metadata['format']['duration']) : null;
        abort_if($asset->media_type === 'video' && $duration !== null && $duration > $this->settingNumber('video_max_seconds', (int) config('indoor.media.video_max_seconds', 60)), 422, 'O vídeo excede a duração máxima configurada.');
        $extension = $asset->media_type === 'video' ? 'mp4' : 'm4a';
        $processedPath = $output.'.'.$extension;
        $args = $asset->media_type === 'video'
            ? [$ffmpeg, '-y', '-i', $input, '-vf', "scale=w='min(1920,iw)':h='min(1080,ih)':force_original_aspect_ratio=decrease", '-c:v', 'libx264', '-b:v', '4000k', '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart', $processedPath]
            : [$ffmpeg, '-y', '-i', $input, '-vn', '-c:a', 'aac', '-b:a', '128k', $processedPath];
        $process = new Process($args);
        $process->setTimeout(600);
        $process->mustRun();
        $bytes = file_get_contents($processedPath);
        $this->replaceObject($asset, 'processed', $original->disk, Str::beforeLast($original->storage_key, '.').'-processed.'.$extension, $bytes);
        $asset->forceFill(['status' => 'ready', 'orientation' => $asset->media_type === 'video' ? 'horizontal' : 'unknown', 'duration_seconds' => $duration, 'processed_at' => now(), 'error_code' => null, 'error_message' => null])->save();
        @unlink($input);
        @unlink($output);
        @unlink($processedPath);
    }

    private function replaceObject(MediaAsset $asset, string $kind, string $diskName, string $key, string $contents): void
    {
        $disk = Storage::disk($diskName);
        $old = $asset->objects()->where('kind', $kind)->where('status', 'active')->first();
        if ($old) {
            $disk->delete($old->storage_key);
            $old->forceFill(['status' => 'deleted', 'deleted_at' => now()])->save();
        }
        abort_unless($disk->put($key, $contents), 503, 'Não foi possível gravar o derivado da mídia.');
        MediaObject::create(['media_asset_id' => $asset->id, 'kind' => $kind, 'disk' => $diskName, 'storage_key' => $key, 'bytes' => strlen($contents), 'checksum_sha256' => hash('sha256', $contents)]);
    }

    private function normalizeScope(User $actor, ?int $clientId): ?int
    {
        if ($actor->client_id !== null) {
            abort_if($clientId !== null && $clientId !== $actor->client_id, 404);

            return $actor->client_id;
        }
        if ($clientId === null) {
            abort_unless($this->access->can($actor, 'fallback.manage'), 403);

            return null;
        }
        $this->access->client($actor, $clientId);

        return $clientId;
    }

    private function typeFor(string $mime): ?string
    {
        return self::MIME_TYPES[$mime] ?? null;
    }

    private function limitBytes(string $type): int
    {
        $key = $type === 'image' ? 'image_max_mb' : ($type === 'video' ? 'video_max_mb' : 'audio_max_mb');

        return $this->settingNumber($key, (int) config('indoor.media.'.$key, 10)) * 1024 * 1024;
    }

    private function settingNumber(string $key, int $fallback): int
    {
        $value = DB::table('settings')->where('key', $key)->value('value');
        $decoded = $value === null ? null : json_decode($value, true);

        return is_numeric($decoded) ? (int) $decoded : $fallback;
    }

    private function assertVisible(User $actor, MediaAsset $asset): void
    {
        abort_unless($this->visible($actor)->whereKey($asset->id)->exists(), 404);
    }
}
