<?php

namespace App\Http\Middleware;

use App\Services\TvCredentialService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class EnsureTvCredential
{
    public function handle(Request $request, Closure $next): Response
    {
        $credential = app(TvCredentialService::class)->resolve((string) $request->bearerToken());
        if (! $credential) {
            return response()->json(['message' => 'Credencial de TV inválida ou revogada.'], 401);
        }

        $request->attributes->set('tv_credential', $credential);
        $request->attributes->set('tv_device', $credential->device);
        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
