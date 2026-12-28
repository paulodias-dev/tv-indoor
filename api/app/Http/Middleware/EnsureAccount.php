<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\Access;
use App\Services\Audit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

final class EnsureAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && (! $request->hasSession() || ! app(Access::class)->eligible($user)
                || (int) $request->session()->get('auth_version') !== $user->auth_version)) {
            if ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
            }

            return response()->json(['message' => 'Sessão encerrada ou acesso não autorizado.'], 401);
        }
        if ($request->is('api/v1/auth/login')) {
            $request->merge(['remember' => false]);
        }
        if ($request->is('api/v1/auth/two-factor-challenge')) {
            $challenged = User::find($request->session()->get('login.id'));
            if (! $challenged || ! app(Access::class)->eligible($challenged)
                || (int) $request->session()->get('challenge_version') !== $challenged->auth_version
                || (int) $request->session()->get('challenge_until') < now()->timestamp) {
                $request->session()->forget(['login.id', 'login.remember', 'challenge_version', 'challenge_until']);

                return response()->json(['message' => 'Desafio expirado. Faça login novamente.'], 422);
            }
        }
        $response = $next($request);
        // Não registrar corpo, código ou segredo. Fortify protege a confirmação de senha.
        if ($user && $response->isSuccessful() && in_array($request->method(), ['POST', 'DELETE'], true)
            && $request->is('api/v1/auth/user/*two-factor*', 'api/v1/auth/user/two-factor*')) {
            Audit::record('security.2fa_change', $user, entity: 'user', id: $user->id, details: ['method' => $request->method()]);
        }
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
