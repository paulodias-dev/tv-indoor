<?php

namespace App\Http\Controllers;

use App\Services\Access;
use App\Services\TvPairingService;
use Illuminate\Http\Request;

final class TvPairingController extends Controller
{
    public function __construct(private TvPairingService $pairings, private Access $access) {}

    public function start(Request $request)
    {
        $data = $request->validate([
            'orientation' => 'required|in:horizontal,vertical', 'device_name' => 'sometimes|nullable|string|max:120',
            'app_version' => 'sometimes|nullable|string|max:80', 'browser' => 'sometimes|nullable|string|max:120',
        ]);

        return response()->json($this->pairings->start($data, $request), 201);
    }

    public function poll(Request $request, string $publicId)
    {
        $secret = (string) $request->query('secret');

        return response()->json($this->pairings->poll($publicId, $secret));
    }

    public function claim(Request $request, string $publicId)
    {
        $secret = (string) ($request->input('secret') ?: $request->query('secret'));

        return response()->json($this->pairings->claim($publicId, $secret));
    }

    public function cancel(Request $request, string $publicId)
    {
        $secret = (string) ($request->input('secret') ?: $request->query('secret'));

        return response()->json($this->pairings->cancel($publicId, $secret));
    }

    public function pending(Request $request)
    {
        $this->access->require($request->user(), 'tv.pair');

        return response()->json($this->pairings->pending($request->user()));
    }

    public function approve(Request $request, string $publicId)
    {
        $actor = $request->user();
        $this->access->require($actor, 'tv.pair');
        $data = $request->validate([
            'code' => 'required|string|min:6|max:12', 'client_id' => 'required|integer', 'point_id' => 'required|integer',
            'tv_device_id' => 'sometimes|nullable|integer', 'name' => 'sometimes|nullable|string|max:120',
        ]);

        return response()->json($this->pairings->approve($actor, $publicId, $data));
    }

    public function decline(Request $request, string $publicId)
    {
        $actor = $request->user();
        $this->access->require($actor, 'tv.pair');

        return response()->json($this->pairings->decline($actor, $publicId));
    }
}
