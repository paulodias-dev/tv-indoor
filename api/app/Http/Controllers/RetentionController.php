<?php

namespace App\Http\Controllers;

use App\Services\Access;
use App\Services\RetentionService;
use Illuminate\Http\Request;

final class RetentionController extends Controller
{
    public function runs(Request $request, RetentionService $retention)
    {
        app(Access::class)->require($request->user(), 'retention.manage');

        return response()->json($retention->runs($request->user()));
    }

    public function execute(Request $request, RetentionService $retention)
    {
        $actor = $request->user();
        app(Access::class)->require($actor, 'retention.manage');
        $data = $request->validate(['apply' => ['sometimes', 'boolean']]);

        return response()->json($retention->run((bool) ($data['apply'] ?? false), $actor));
    }

    public function holds(Request $request, RetentionService $retention)
    {
        app(Access::class)->require($request->user(), 'retention.manage');

        return response()->json($retention->holds($request->user()));
    }

    public function createHold(Request $request, RetentionService $retention)
    {
        $actor = $request->user();
        app(Access::class)->require($actor, 'retention.manage');
        $data = $request->validate(RetentionService::validationRules());

        return response()->json($retention->createHold($actor, $data), 201);
    }

    public function releaseHold(Request $request, int $id, RetentionService $retention)
    {
        $actor = $request->user();
        app(Access::class)->require($actor, 'retention.manage');

        return response()->json($retention->releaseHold($actor, $id));
    }
}
