<?php

namespace App\Http\Controllers;

use App\Services\Access;
use App\Services\AdvertisementService;
use Illuminate\Http\Request;

final class AdvertisementController extends Controller
{
    public function __construct(private Access $access, private AdvertisementService $ads) {}

    public function index(Request $request)
    {
        $actor = $request->user();
        $this->access->require($actor, 'ads.view');
        $this->ads->expireDue();
        $filters = $request->validate(['q' => 'sometimes|nullable|string|max:180', 'status' => 'sometimes|nullable|in:draft,scheduled,active,paused,expired,archived', 'client_id' => 'sometimes|nullable|integer']);
        $query = $this->ads->visible($actor)->with(['variants.media', 'variants.audio', 'targets']);
        if (filled($filters['q'] ?? null)) {
            $query->where('title', 'like', '%'.trim($filters['q']).'%');
        }
        foreach (['status', 'client_id'] as $field) {
            if (array_key_exists($field, $filters) && $filters[$field] !== null) {
                $query->where($field, $filters[$field]);
            }
        }
        $page = $query->orderBy('sort_order')->orderByDesc('id')->paginate(25);
        $page->setCollection($page->getCollection()->map(fn ($ad) => $this->ads->present($ad)));

        return $page;
    }

    public function store(Request $request)
    {
        $actor = $request->user();
        $this->access->require($actor, 'ads.create');
        $data = $this->data($request, false);

        return response()->json($this->ads->present($this->ads->create($actor, $data)), 201);
    }

    public function show(Request $request, int $id)
    {
        $this->access->require($request->user(), 'ads.view');

        return response()->json($this->ads->present($this->ads->find($request->user(), $id)));
    }

    public function update(Request $request, int $id)
    {
        $actor = $request->user();
        $this->access->require($actor, 'ads.update');

        return response()->json($this->ads->present($this->ads->update($actor, $this->ads->find($actor, $id), $this->data($request, true))));
    }

    public function variant(Request $request, int $id)
    {
        $actor = $request->user();
        $this->access->require($actor, 'ads.update');
        $data = $request->validate(['orientation' => 'required|in:horizontal,vertical', 'media_id' => 'required|integer', 'audio_media_id' => 'sometimes|nullable|integer', 'volume_percent' => 'sometimes|integer|min:0|max:100']);
        $variant = $this->ads->setVariant($actor, $this->ads->find($actor, $id), $data);

        return response()->json(['id' => $variant->id, 'orientation' => $variant->orientation, 'media_id' => $variant->media_asset_id, 'audio_media_id' => $variant->audio_asset_id, 'status' => $variant->status], 201);
    }

    public function targets(Request $request, int $id)
    {
        $actor = $request->user();
        $this->access->require($actor, 'ads.update');
        $data = $request->validate(['targets' => 'required|array|max:500', 'targets.*.unit_id' => 'sometimes|nullable|integer', 'targets.*.point_id' => 'sometimes|nullable|integer', 'targets.*.tv_device_id' => 'sometimes|nullable|integer', 'targets.*.sort_order' => 'sometimes|integer|min:0']);

        return response()->json($this->ads->present($this->ads->syncTargets($actor, $this->ads->find($actor, $id), $data['targets'])));
    }

    public function preview(Request $request, int $id)
    {
        $actor = $request->user();
        $this->access->require($actor, 'ads.preview');

        return response()->json($this->ads->preview($actor, $this->ads->find($actor, $id)));
    }

    public function publish(Request $request, int $id)
    {
        $actor = $request->user();
        $this->access->require($actor, 'ads.publish');

        return response()->json($this->ads->present($this->ads->publish($actor, $this->ads->find($actor, $id))));
    }

    public function status(Request $request, int $id)
    {
        $actor = $request->user();
        $data = $request->validate(['status' => 'required|in:pause,play,archive']);
        $this->access->require($actor, $data['status'] === 'pause' ? 'ads.pause' : ($data['status'] === 'play' ? 'ads.play' : 'ads.archive'));

        return response()->json($this->ads->present($this->ads->changeStatus($actor, $this->ads->find($actor, $id), $data['status'])));
    }

    public function reorder(Request $request, int $id)
    {
        $actor = $request->user();
        $this->access->require($actor, 'ads.reorder');
        $data = $request->validate(['sort_order' => 'required|integer|min:0']);

        return response()->json($this->ads->present($this->ads->reorder($actor, $this->ads->find($actor, $id), $data['sort_order'])));
    }

    private function data(Request $request, bool $update): array
    {
        return $request->validate([
            'client_id' => $update ? 'prohibited' : 'sometimes|nullable|integer', 'is_fallback' => $update ? 'prohibited' : 'sometimes|boolean',
            'title' => [$update ? 'sometimes' : 'required', 'string', 'max:180'], 'category' => 'sometimes|nullable|string|max:120',
            'description' => 'sometimes|nullable|string|max:5000', 'duration_seconds' => 'sometimes|integer|min:1|max:60',
            'starts_at' => 'sometimes|nullable|date', 'ends_at' => 'sometimes|nullable|date', 'timezone' => 'sometimes|string|max:64',
        ]);
    }
}
