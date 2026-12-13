<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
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
        Schema::defaultStringLength(191);

        if (app()->environment('production') && (bool) config('services.whatsapp.simulation')) {
            throw new LogicException('Mode simulasi WhatsApp tidak boleh aktif di production.');
        }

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
