<?php

namespace App\Http\Controllers;

use App\Services\Access;
use App\Services\ManifestService;
use Illuminate\Http\Request;

final class ManifestController extends Controller
{
    public function __construct(private Access $access, private ManifestService $manifest) {}

    public function client(Request $request, int $clientId)
    {
        $actor = $request->user();
        $this->access->require($actor, 'ads.view');
        $client = $this->access->client($actor, $clientId);
        $data = $request->validate(['orientation' => 'sometimes|in:horizontal,vertical', 'unit_id' => 'sometimes|nullable|integer', 'point_id' => 'sometimes|nullable|integer', 'tv_device_id' => 'sometimes|nullable|integer']);

        return response()->json($this->manifest->build($client, $data['orientation'] ?? 'horizontal', $data['unit_id'] ?? null, $data['point_id'] ?? null, $data['tv_device_id'] ?? null));
    }
}
