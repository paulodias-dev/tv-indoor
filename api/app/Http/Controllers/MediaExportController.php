<?php

namespace App\Http\Controllers;

use App\Services\Access;
use App\Services\MediaExportService;
use Illuminate\Http\Request;

final class MediaExportController extends Controller
{
    public function __construct(private Access $access, private MediaExportService $exports) {}

    public function store(Request $request)
    {
        $actor = $request->user();
        $this->access->require($actor, 'media.backup');
        $data = $request->validate(['media_ids' => 'required|array|min:1|max:500', 'media_ids.*' => 'required|integer|distinct']);

        return response()->json($this->exports->present($this->exports->create($actor, $data['media_ids'])), 202);
    }

    public function show(Request $request, int $id)
    {
        $this->access->require($request->user(), 'media.backup');

        return response()->json($this->exports->present($this->exports->find($request->user(), $id)));
    }

    public function confirmBackup(Request $request, int $id)
    {
        $actor = $request->user();
        $this->access->require($actor, 'media.backup');
        $export = $this->exports->confirm($actor, $this->exports->find($actor, $id));

        return response()->json($this->exports->present($export));
    }

    public function download(Request $request, int $id)
    {
        $this->access->require($request->user(), 'media.backup');

        return $this->exports->download($this->exports->find($request->user(), $id));
    }
}
