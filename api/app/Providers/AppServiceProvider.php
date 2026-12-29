<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Access;
use App\Services\Audit;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Events\TwoFactorAuthenticationChallenged;
use Laravel\Fortify\Events\TwoFactorAuthenticationFailed;
use Laravel\Fortify\Fortify;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        RateLimiter::for('login', fn (Request $r) => [
            Limit::perMinute(5)->by(hash('sha256', strtolower((string) $r->input('email')).'|'.$r->ip())),
            Limit::perMinute(30)->by($r->ip()),
        ]);
        RateLimiter::for('two-factor', fn (Request $r) => Limit::perMinute(5)->by((string) $r->session()->get('login.id', $r->ip())));
        RateLimiter::for('auth-requests', fn (Request $r) => Limit::perMinute(60)->by($r->ip()));
        RateLimiter::for('reset', fn (Request $r) => [Limit::perMinute(3)->by(hash('sha256', strtolower((string) $r->input('email')).'|'.$r->ip())), Limit::perMinute(15)->by($r->ip())]);
        RateLimiter::for('tv-pairing', fn (Request $r) => Limit::perMinute(10)->by($r->ip()));
        RateLimiter::for('tv-poll', fn (Request $r) => Limit::perMinute(60)->by($r->ip().'|'.(string) $r->route('publicId')));
        RateLimiter::for('tv-runtime', fn (Request $r) => Limit::perMinute(180)->by((string) ($r->attributes->get('tv_device')?->id ?? $r->ip())));
        RateLimiter::for('tv-media', fn (Request $r) => Limit::perMinute(300)->by(hash('sha256', $r->ip().'|'.(string) $r->query('device_id'))));

        Fortify::authenticateUsing(function (Request $r) {
            $user = User::where('email', strtolower(trim((string) $r->input('email'))))->first();
            if (! $user || ! Hash::check((string) $r->input('password'), $user->password) || ! app(Access::class)->eligible($user)) {
                return null;
            }
            if (Hash::needsRehash($user->password)) {
                $user->forceFill(['password' => Hash::make((string) $r->input('password'))])->save();
            }

            return $user;
        });
        ResetPassword::createUrlUsing(fn ($user, $token) => rtrim(config('indoor.frontend_url'), '/').'/reset-password?'.http_build_query(['token' => $token, 'email' => $user->email]));
        Event::listen(TwoFactorAuthenticationChallenged::class, function ($event) {
            if (request()->hasSession()) {
                request()->session()->put(['challenge_version' => $event->user->auth_version, 'challenge_until' => now()->addMinutes(5)->timestamp]);
            }
            Audit::record('security.2fa_challenge', $event->user);
        });
        Event::listen(TwoFactorAuthenticationFailed::class, fn ($event) => Audit::record('security.2fa_failed', $event->user, result: 'denied'));
        Event::listen(Login::class, function (Login $event) {
            if (! $event->user instanceof User) {
                return;
            }
            $event->user->forceFill(['last_login_at' => now()])->save();
            if (request()->hasSession()) {
                request()->session()->put('auth_version', $event->user->auth_version);
                request()->session()->forget(['challenge_version', 'challenge_until']);
            }
            Audit::record('auth.login', $event->user);
        });
        Event::listen(Logout::class, function (Logout $event) {
            if ($event->user instanceof User) {
                Audit::record('auth.logout', $event->user);
            }
        });
        Event::listen(Failed::class, fn (Failed $event) => Audit::record('auth.failed', null, result: 'denied'));
    }
}
