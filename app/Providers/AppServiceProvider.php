<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use LogicException;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        TrustProxies::at(config('app.trusted_proxies'));
        Schema::defaultStringLength(191);

        if (app()->environment('production') && (bool) config('services.whatsapp.simulation')) {
            throw new LogicException('Mode simulasi WhatsApp tidak boleh aktif di production.');
        }

        RateLimiter::for('auth-login', function (Request $request): array {
            $identity = strtolower(trim((string) ($request->input('login') ?? $request->input('email'))));
            $identityHash = hash('sha256', $identity);

            return [
                Limit::perMinute(5)->by('login-ip:' . $request->ip()),
                Limit::perMinute(5)->by('login-identity:' . $identityHash),
            ];
        });

        RateLimiter::for('auth-register', fn (Request $request) =>
            Limit::perHour(5)->by('register-ip:' . $request->ip())
        );

        RateLimiter::for('staff-register', fn (Request $request) =>
            Limit::perHour(5)->by('staff-register-ip:' . $request->ip())
        );

        RateLimiter::for('admin-sensitive', function (Request $request): array {
            return [
                Limit::perMinute(120)->by('admin-user:' . ($request->user()?->id ?? 'guest')),
                Limit::perMinute(120)->by('admin-ip:' . $request->ip()),
            ];
        });

        RateLimiter::for('admin-invitation-issue', function (Request $request): array {
            return [
                Limit::perHour(5)->by('admin-invite-user:' . ($request->user()?->id ?? 'guest')),
                Limit::perHour(5)->by('admin-invite-ip:' . $request->ip()),
            ];
        });

        RateLimiter::for('public-otp-request', function (Request $request): array {
            $phone = $request->input('phone') ?? $request->user()?->phone;
            $normalizedPhone = preg_replace('/\D+/', '', (string) $phone);

            return [
                Limit::perMinutes(10, 3)->by('otp-phone:' . $normalizedPhone),
                Limit::perMinutes(10, 10)->by('otp-ip:' . $request->ip()),
            ];
        });

        RateLimiter::for('public-submit', fn (Request $request) =>
            Limit::perMinute(10)->by('application-submit:' . $request->ip())
        );

        RateLimiter::for('public-track', fn (Request $request) =>
            Limit::perMinute(10)->by('application-track:' . $request->ip())
        );

        RateLimiter::for('warga-phone-verify', fn (Request $request) => [
            Limit::perMinute(5)->by('phone-verify-user:' . $request->user()?->id),
            Limit::perMinute(5)->by('phone-verify-ip:' . $request->ip()),
        ]);
    }
}
