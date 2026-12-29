<?php

namespace App\Http\Controllers;

use App\Models\MediaAsset;
use App\Services\Access;
use App\Services\Audit;
use App\Services\MediaService;
use Illuminate\Http\Request;

final class MediaController extends Controller
{
    public function __construct(private Access $access, private MediaService $media) {}

    public function index(Request $request)
    {
        $actor = $request->user();
        $this->access->require($actor, 'media.view');
        $filters = $request->validate([
            'q' => 'sometimes|nullable|string|max:180', 'client_id' => 'sometimes|nullable|integer',
            'media_type' => 'sometimes|nullable|in:image,video,audio', 'orientation' => 'sometimes|nullable|in:horizontal,vertical,square,unknown',
            'status' => 'sometimes|nullable|in:uploading,processing,ready,failed,archived,deleting,deleted',
            'unused_months' => 'sometimes|nullable|integer|min:1|max:120', 'never_used' => 'sometimes|boolean',
        ]);
        $query = $this->media->visible($actor);
        if (filled($filters['q'] ?? null)) {
            $query->where('title', 'like', '%'.trim($filters['q']).'%');
        }
        foreach (['client_id', 'media_type', 'orientation', 'status'] as $field) {
            if (array_key_exists($field, $filters) && $filters[$field] !== null) {
                $query->where($field, $filters[$field]);
            }
        }
        if (($filters['never_used'] ?? false) === true) {
            $query->whereNull('last_played_at');
        }
        if (filled($filters['unused_months'] ?? null)) {
            $query->where(fn ($q) => $q->whereNull('last_played_at')->orWhere('last_played_at', '<', now()->subMonths((int) $filters['unused_months'])));
        }
        $page = $query->latest('id')->paginate(25);
        $page->setCollection($page->getCollection()->map(fn (MediaAsset $asset) => $this->media->present($asset)));

        return $page;
    }

    public function summary(Request $request)
    {
        $actor = $request->user();
        $this->access->require($actor, 'media.view');

        return response()->json($this->media->summary($actor));
    }

    public function store(Request $request)
    {
        $actor = $request->user();
        $this->access->require($actor, 'media.upload');
        $data = $request->validate(['title' => 'required|string|max:180', 'client_id' => 'sometimes|nullable|integer', 'file' => 'required|file|max:512000']);
        $asset = $this->media->upload($actor, isset($data['client_id']) ? (int) $data['client_id'] : null, $data['title'], $data['file']);

        return response()->json($this->media->present($asset), 201);
    }

    public function show(Request $request, int $id)
    {
        $this->access->require($request->user(), 'media.view');

        return response()->json($this->media->present($this->media->find($request->user(), $id)));
    }

    public function archive(Request $request, int $id)
    {
        $actor = $request->user();
        $this->access->require($actor, 'media.archive');

        return response()->json($this->media->present($this->media->archive($actor, $this->media->find($actor, $id))));
    }

    public function restore(Request $request, int $id)
    {
        $actor = $request->user();
        $this->access->require($actor, 'media.restore');

        return response()->json($this->media->present($this->media->restore($actor, $this->media->find($actor, $id))));
    }

    public function destroy(Request $request, int $id)
    {
        $actor = $request->user();
        $this->access->require($actor, 'media.delete_permanently');
        $data = $request->validate(['confirm' => 'required|accepted', 'motive' => 'required|string|min:3|max:500']);
        $result = $this->media->permanentlyDelete($actor, $this->media->find($actor, $id), $data['motive']);

        return response()->json($result);
    }

    public function download(Request $request, int $id)
    {
        $actor = $request->user();
        $this->access->require($actor, 'media.download');
        $asset = $this->media->find($actor, $id);
        Audit::record('media.download', $actor, $asset->client_id, 'media_asset', $asset->id);

        return $this->media->download($asset);
    }

    public function reconcile(Request $request)
    {
        $actor = $request->user();
        $this->access->require($actor, 'storage.global.view');
        $data = $request->validate(['apply' => 'sometimes|boolean']);

        return response()->json($this->media->reconcile($actor, (bool) ($data['apply'] ?? false)));
    }
}
