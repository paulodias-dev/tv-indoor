<?php

namespace App\Services;

use App\Jobs\RenderAdVariantJob;
use App\Models\AdTarget;
use App\Models\AdVariant;
use App\Models\AdVersion;
use App\Models\Advertisement;
use App\Models\Client;
use App\Models\MediaAsset;
use App\Models\Point;
use App\Models\TvDevice;
use App\Models\Unit;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class AdvertisementService
{
    public function __construct(private Access $access, private MediaService $media, private ManifestService $manifest) {}

    public function visible(User $actor): Builder
    {
        $query = Advertisement::query();
        if ($actor->client_id !== null) {
            return $query->where('client_id', $actor->client_id);
        }
        if ($actor->is_super_admin) {
            return $query;
        }

        return $query->where(function ($scope) use ($actor): void {
            $scope->whereIn('client_id', $this->access->clients($actor)->select('clients.id'));
            if ($this->access->can($actor, 'fallback.manage')) {
                $scope->orWhereNull('client_id');
            }
        });
    }

    public function find(User $actor, int $id): Advertisement
    {
        return $this->visible($actor)->with(['variants.media', 'variants.audio', 'variants.renderedMedia', 'targets', 'versions'])->findOrFail($id);
    }

    public function create(User $actor, array $data): Advertisement
    {
        $clientId = $data['client_id'] ?? $actor->client_id;
        $fallback = (bool) ($data['is_fallback'] ?? false);
        if ($clientId === null) {
            $this->access->require($actor, 'fallback.manage');
            abort_unless($fallback, 422, 'Publicidade da matriz precisa ser marcada como fallback institucional.');
        } else {
            $this->access->client($actor, (int) $clientId);
            abort_if($fallback, 422, 'Fallback institucional não pertence a um cliente.');
        }
        $ad = Advertisement::create([
            'client_id' => $clientId, 'is_fallback' => $fallback, 'title' => trim($data['title']), 'category' => $data['category'] ?? null,
            'description' => $data['description'] ?? null, 'duration_seconds' => $data['duration_seconds'] ?? config('indoor.advertising.default_duration_seconds', 60),
            'starts_at' => $this->date($data['starts_at'] ?? null), 'ends_at' => $this->date($data['ends_at'] ?? null),
            'timezone' => $data['timezone'] ?? config('indoor.access_timezone', 'UTC'), 'created_by' => $actor->id, 'updated_by' => $actor->id,
        ]);
        $this->assertDateOrder($ad);
        Audit::record('ads.create', $actor, $clientId, 'advertisement', $ad->id);

        return $ad->fresh(['variants', 'targets']);
    }

    public function update(User $actor, Advertisement $ad, array $data): Advertisement
    {
        $this->assertVisible($actor, $ad);
        abort_if(in_array($ad->status, ['archived', 'expired'], true), 409, 'Publicidade arquivada ou expirada não pode ser reativada; crie uma nova versão.');
        $fields = array_intersect_key($data, array_flip(['title', 'category', 'description', 'duration_seconds', 'timezone']));
        if (array_key_exists('starts_at', $data)) {
            $fields['starts_at'] = $this->date($data['starts_at']);
        }
        if (array_key_exists('ends_at', $data)) {
            $fields['ends_at'] = $this->date($data['ends_at']);
        }
        $fields['updated_by'] = $actor->id;
        $ad->forceFill([...$fields, 'version' => $ad->version + 1, 'status' => 'draft', 'previewed_at' => null])->save();
        $this->assertDateOrder($ad->fresh());
        $this->manifest->bump($ad->client_id);
        Audit::record('ads.update', $actor, $ad->client_id, 'advertisement', $ad->id, ['fields' => array_keys($fields)]);

        return $this->find($actor, $ad->id);
    }

    public function setVariant(User $actor, Advertisement $ad, array $data): AdVariant
    {
        $this->assertVisible($actor, $ad);
        $asset = $this->media->find($actor, (int) $data['media_id']);
        $this->assertAssetScope($ad, $asset);
        abort_unless(in_array($asset->media_type, ['image', 'video'], true), 422, 'A variante visual precisa ser uma imagem ou vídeo.');
        $audio = null;
        if (! empty($data['audio_media_id'])) {
            $audio = $this->media->find($actor, (int) $data['audio_media_id']);
            $this->assertAssetScope($ad, $audio);
            abort_unless($audio->media_type === 'audio', 422, 'O fundo musical precisa ser um arquivo de áudio.');
        }
        $status = $audio ? 'processing' : ($asset->isReady() ? 'ready' : 'failed');
        $variant = AdVariant::updateOrCreate(
            ['advertisement_id' => $ad->id, 'orientation' => $data['orientation']],
            ['media_asset_id' => $asset->id, 'audio_asset_id' => $audio?->id, 'volume_percent' => $data['volume_percent'] ?? 100, 'status' => $status, 'duration_seconds' => $ad->duration_seconds, 'error_message' => $audio ? null : ($asset->isReady() ? null : 'Mídia visual ainda não está pronta.')]
        );
        $ad->forceFill(['version' => $ad->version + 1, 'status' => 'draft', 'previewed_at' => null, 'updated_by' => $actor->id])->save();
        if ($audio) {
            RenderAdVariantJob::dispatch($variant->id);
        }
        $this->manifest->bump($ad->client_id);
        Audit::record('ads.variant', $actor, $ad->client_id, 'ad_variant', $variant->id, ['orientation' => $variant->orientation, 'audio' => (bool) $audio]);

        return $variant->fresh(['media', 'audio']);
    }

    public function syncTargets(User $actor, Advertisement $ad, array $targets): Advertisement
    {
        $this->assertVisible($actor, $ad);
        abort_unless($ad->client_id !== null, 422, 'Fallback institucional não recebe destinos de clientes.');
        $clientId = $ad->client_id;
        $rows = [];
        $seen = [];
        foreach ($targets as $target) {
            $unitId = $target['unit_id'] ?? null;
            $pointId = $target['point_id'] ?? null;
            $tvId = $target['tv_device_id'] ?? null;
            if ($unitId !== null) {
                abort_unless(Unit::whereKey($unitId)->where('client_id', $clientId)->exists(), 422, 'Unidade fora do cliente da publicidade.');
            }
            if ($pointId !== null) {
                $point = Point::whereKey($pointId)->where('client_id', $clientId)->first();
                abort_unless($point, 422, 'Ponto fora do cliente da publicidade.');
                if ($unitId !== null) {
                    abort_unless($point->unit_id === (int) $unitId, 422, 'Ponto fora da unidade informada.');
                }
            }
            if ($tvId !== null) {
                $tv = TvDevice::whereKey($tvId)->where('client_id', $clientId)->first();
                abort_unless($tv, 422, 'TV fora do cliente da publicidade.');
                if ($pointId !== null) {
                    abort_unless($tv->point_id === (int) $pointId, 422, 'TV fora do ponto informado.');
                } elseif ($unitId !== null) {
                    abort_unless(Point::whereKey($tv->point_id)->where('unit_id', $unitId)->exists(), 422, 'TV fora da unidade informada.');
                }
            }
            abort_if($unitId === null && $pointId === null && $tvId === null, 422, 'Informe pelo menos um destino.');
            $hash = sha1(json_encode([$unitId, $pointId, $tvId], JSON_THROW_ON_ERROR));
            if (isset($seen[$hash])) {
                continue;
            }
            $seen[$hash] = true;
            $rows[] = ['advertisement_id' => $ad->id, 'client_id' => $clientId, 'unit_id' => $unitId, 'point_id' => $pointId, 'tv_device_id' => $tvId, 'target_hash' => $hash, 'sort_order' => $target['sort_order'] ?? 0, 'created_at' => now(), 'updated_at' => now()];
        }
        DB::transaction(function () use ($ad, $rows, $actor): void {
            $ad->targets()->delete();
            if ($rows) {
                AdTarget::insert($rows);
            }
            $ad->forceFill(['version' => $ad->version + 1, 'status' => 'draft', 'previewed_at' => null, 'updated_by' => $actor->id])->save();
        });
        $this->manifest->bump($ad->client_id);
        Audit::record('ads.targets', $actor, $ad->client_id, 'advertisement', $ad->id, ['count' => count($rows)]);

        return $this->find($actor, $ad->id);
    }

    public function preview(User $actor, Advertisement $ad): array
    {
        $this->assertVisible($actor, $ad);
        $ad->load(['variants.media', 'variants.audio', 'variants.renderedMedia', 'targets']);
        abort_if($ad->variants->isEmpty(), 422, 'Cadastre ao menos uma variante antes da prévia.');
        abort_if($ad->variants->contains(fn ($variant) => ! $this->variantReady($variant)), 422, 'Todas as variantes precisam estar prontas para a prévia.');
        $ad->forceFill(['previewed_at' => now()])->save();
        Audit::record('ads.preview', $actor, $ad->client_id, 'advertisement', $ad->id);

        return $this->present($ad->fresh(['variants.media', 'variants.audio', 'variants.renderedMedia', 'targets']));
    }

    public function publish(User $actor, Advertisement $ad): Advertisement
    {
        $this->assertVisible($actor, $ad);
        $ad->load(['variants.media', 'variants.audio', 'variants.renderedMedia', 'targets']);
        abort_unless($ad->previewed_at !== null, 422, 'A prévia é obrigatória antes de publicar.');
        abort_if($ad->variants->isEmpty() || $ad->variants->contains(fn ($variant) => ! $this->variantReady($variant)), 422, 'Há variante sem mídia pronta para publicação.');
        $this->assertDateOrder($ad);
        $status = $ad->starts_at && $ad->starts_at->isFuture() ? 'scheduled' : 'active';
        $ad->forceFill(['status' => $status, 'published_at' => now(), 'updated_by' => $actor->id])->save();
        AdVersion::updateOrCreate(['advertisement_id' => $ad->id, 'version' => $ad->version], ['status' => $status, 'snapshot' => $this->snapshot($ad), 'created_by' => $actor->id, 'previewed_at' => $ad->previewed_at, 'published_at' => now()]);
        $this->manifest->bump($ad->client_id);
        Audit::record('ads.publish', $actor, $ad->client_id, 'advertisement', $ad->id, ['version' => $ad->version, 'status' => $status]);

        return $this->find($actor, $ad->id);
    }

    public function changeStatus(User $actor, Advertisement $ad, string $status): Advertisement
    {
        $this->assertVisible($actor, $ad);
        if ($status === 'play') {
            abort_if(in_array($ad->status, ['archived', 'expired'], true) || ($ad->ends_at?->isPast()), 409, 'Publicidade expirada ou arquivada não pode voltar a tocar.');
            abort_unless($ad->previewed_at !== null, 422, 'A prévia é obrigatória antes de tocar.');
            $newStatus = $ad->starts_at?->isFuture() ? 'scheduled' : 'active';
        } elseif ($status === 'pause') {
            $newStatus = 'paused';
        } elseif ($status === 'archive') {
            $newStatus = 'archived';
        } else {
            abort(422, 'Estado de publicidade inválido.');
        }
        $ad->forceFill(['status' => $newStatus, 'paused_at' => $newStatus === 'paused' ? now() : null, 'archived_at' => $newStatus === 'archived' ? now() : null, 'updated_by' => $actor->id])->save();
        $this->manifest->bump($ad->client_id);
        Audit::record('ads.status', $actor, $ad->client_id, 'advertisement', $ad->id, ['status' => $newStatus]);

        return $this->find($actor, $ad->id);
    }

    public function reorder(User $actor, Advertisement $ad, int $sortOrder): Advertisement
    {
        $this->assertVisible($actor, $ad);
        abort_unless($sortOrder >= 0, 422);
        $ad->forceFill(['sort_order' => $sortOrder, 'version' => $ad->version + 1, 'updated_by' => $actor->id])->save();
        $this->manifest->bump($ad->client_id);
        Audit::record('ads.reorder', $actor, $ad->client_id, 'advertisement', $ad->id, ['sort_order' => $sortOrder]);

        return $this->find($actor, $ad->id);
    }

    public function expireDue(): void
    {
        $expired = Advertisement::whereIn('status', ['active', 'scheduled'])->whereNotNull('ends_at')->where('ends_at', '<', now())->get(['id', 'client_id']);
        if ($expired->isEmpty()) {
            return;
        }
        Advertisement::whereIn('id', $expired->pluck('id'))->update(['status' => 'expired']);
        foreach ($expired->pluck('client_id')->unique() as $clientId) {
            $this->manifest->bump($clientId);
        }
    }

    public function present(Advertisement $ad): array
    {
        $ad->loadMissing(['variants.media', 'variants.audio', 'variants.renderedMedia', 'targets']);

        return [
            'id' => $ad->id, 'client_id' => $ad->client_id, 'is_fallback' => $ad->is_fallback, 'title' => $ad->title,
            'category' => $ad->category, 'description' => $ad->description, 'status' => $ad->status, 'duration_seconds' => $ad->duration_seconds,
            'starts_at' => $ad->starts_at?->toISOString(), 'ends_at' => $ad->ends_at?->toISOString(), 'timezone' => $ad->timezone,
            'sort_order' => $ad->sort_order, 'version' => $ad->version, 'previewed_at' => $ad->previewed_at?->toISOString(),
            'published_at' => $ad->published_at?->toISOString(), 'variants' => $ad->variants->map(fn ($variant) => [
                'id' => $variant->id, 'orientation' => $variant->orientation, 'media_id' => $variant->media_asset_id, 'audio_media_id' => $variant->audio_asset_id,
                'volume_percent' => $variant->volume_percent, 'status' => $variant->status, 'duration_seconds' => $variant->duration_seconds,
                'media_status' => $variant->media?->status, 'audio_status' => $variant->audio?->status, 'error_message' => $variant->error_message,
            ])->values(), 'targets' => $ad->targets->map(fn ($target) => ['unit_id' => $target->unit_id, 'point_id' => $target->point_id, 'tv_device_id' => $target->tv_device_id, 'sort_order' => $target->sort_order])->values(),
            'created_at' => $ad->created_at?->toISOString(), 'updated_at' => $ad->updated_at?->toISOString(),
        ];
    }

    private function assertVisible(User $actor, Advertisement $ad): void
    {
        abort_unless($this->visible($actor)->whereKey($ad->id)->exists(), 404);
    }

    private function assertAssetScope(Advertisement $ad, MediaAsset $asset): void
    {
        abort_unless($asset->client_id === $ad->client_id, 422, 'A mídia precisa pertencer ao mesmo escopo da publicidade.');
        abort_unless($asset->status === 'ready', 422, 'A mídia ainda não está pronta.');
    }

    private function variantReady(AdVariant $variant): bool
    {
        $asset = $variant->renderedMedia ?: $variant->media;

        return $variant->status === 'ready' && $asset?->isReady();
    }

    private function date(?string $value): ?CarbonImmutable
    {
        return filled($value) ? CarbonImmutable::parse($value)->utc() : null;
    }

    private function assertDateOrder(Advertisement $ad): void
    {
        abort_if($ad->starts_at && $ad->ends_at && $ad->ends_at->lessThanOrEqualTo($ad->starts_at), 422, 'A data final deve ser posterior à inicial.');
    }

    private function snapshot(Advertisement $ad): array
    {
        return ['ad' => $this->present($ad), 'version' => $ad->version, 'captured_at' => now()->toISOString()];
    }
}
