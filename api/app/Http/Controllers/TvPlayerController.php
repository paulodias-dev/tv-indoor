<?php

namespace App\Http\Controllers;

use App\Services\TvRuntimeService;
use Illuminate\Http\Request;

final class TvPlayerController extends Controller
{
    public function __construct(private TvRuntimeService $runtime) {}

    public function sessionStart(Request $request)
    {
        $device = $this->runtime->device($request);
        $data = $request->validate(['app_version' => 'sometimes|nullable|string|max:80', 'browser' => 'sometimes|nullable|string|max:120']);

        return response()->json($this->runtime->startSession($device, $request, $data), 201);
    }

    public function sessionEnd(Request $request)
    {
        return response()->json($this->runtime->endSession($this->runtime->device($request), $request->validate(['session_id' => 'required|uuid', 'reason' => 'sometimes|nullable|string|max:80'])));
    }

    public function manifest(Request $request)
    {
        return response()->json($this->runtime->manifest($this->runtime->device($request)));
    }

    public function heartbeat(Request $request)
    {
        $data = $request->validate([
            'session_id' => 'sometimes|nullable|uuid', 'manifest_revision' => 'sometimes|nullable|string|max:120',
            'playback_status' => 'sometimes|in:waiting,playing,paused,no_content,fallback,error',
            'content_mode' => 'sometimes|in:content,institutional,neutral', 'current_ad_id' => 'sometimes|nullable|integer',
            'current_media_id' => 'sometimes|nullable|integer', 'app_version' => 'sometimes|nullable|string|max:80',
            'browser' => 'sometimes|nullable|string|max:120', 'error_code' => 'sometimes|nullable|string|max:80',
            'error_message' => 'sometimes|nullable|string|max:500',
        ]);

        return response()->json($this->runtime->heartbeat($this->runtime->device($request), $request, $data));
    }

    public function commands(Request $request)
    {
        return response()->json($this->runtime->commands($this->runtime->device($request)));
    }

    public function acknowledge(Request $request, int $id)
    {
        $data = $request->validate([
            'status' => 'required|in:acknowledged,failed', 'result' => 'sometimes|nullable|array',
            'error_code' => 'sometimes|nullable|string|max:80', 'error_message' => 'sometimes|nullable|string|max:500',
        ]);

        return response()->json($this->runtime->acknowledge($this->runtime->device($request), $id, $data));
    }

    public function playbackEvents(Request $request)
    {
        $data = $request->validate([
            'events' => 'required|array|min:1|max:50', 'events.*.event_id' => 'required|string|max:191',
            'events.*.event_type' => 'required|in:started,completed,failed', 'events.*.occurred_at' => 'required|date',
            'events.*.session_id' => 'sometimes|nullable|uuid', 'events.*.ad_id' => 'sometimes|nullable|integer',
            'events.*.media_id' => 'sometimes|nullable|integer', 'events.*.duration_ms' => 'sometimes|nullable|integer|min:0|max:3600000',
            'events.*.error_code' => 'sometimes|nullable|string|max:80',
        ]);

        return response()->json($this->runtime->playbackEvents($this->runtime->device($request), $data['events']));
    }
}
