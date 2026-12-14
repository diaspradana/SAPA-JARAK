<?php

namespace Tests\Feature;

use App\Providers\AppServiceProvider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\PersonalAccessToken;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        TrustProxies::flushState();

        parent::tearDown();
    }

    public function test_every_api_route_outside_explicit_public_and_auth_paths_requires_sanctum(): void
    {
        $publicAuthRoutes = [
            'api/auth/admin-registration-status',
            'api/auth/register',
            'api/auth/register-staff',
            'api/auth/login',
            'api/auth/demo-accounts',
        ];

        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (!str_starts_with($uri, 'api/')) {
                continue;
            }
            if (str_starts_with($uri, 'api/public/')) {
                continue;
            }
            if (in_array($uri, $publicAuthRoutes, true)) {
                continue;
            }

            $this->assertContains(
                'auth:sanctum',
                $route->gatherMiddleware(),
                "{$route->methods()[0]} /{$uri} must require Sanctum authentication."
            );
        }
    }

    public function test_security_headers_are_applied_and_cors_has_no_wildcard_origin(): void
    {
        $this->getJson('/api/auth/admin-registration-status')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'");
        $this->get('/up')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY');

        $origins = config('cors.allowed_origins');
        $this->assertNotContains('*', $origins);
        $this->assertTrue(config('cors.supports_credentials'));
    }

    public function test_api_500_response_does_not_expose_exception_details_when_debug_is_enabled(): void
    {
        config(['app.debug' => true]);
        Route::get('/api/test-security-error', function () {
            throw new \RuntimeException('secret SQL and /srv/private/application.php');
        });

        $this->getJson('/api/test-security-error')
            ->assertStatus(500)
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertExactJson([
                'success' => false,
                'message' => 'Terjadi kesalahan internal.',
            ])
            ->assertDontSee('secret SQL')
            ->assertDontSee('/srv/private');
    }

    public function test_expired_role_token_is_rejected_and_deleted(): void
    {
        $user = User::query()->forceCreate([
            'name' => 'Admin Uji',
            'phone' => '081234567890',
            'password' => bcrypt('secret123'),
            'role' => 'admin',
            'status' => 'active',
        ]);
        $issued = $user->createToken('test');
        $token = $issued->accessToken;
        $token->forceFill([
            'created_at' => now()->subHours(13),
            'expires_at' => now()->addDay(),
        ])->save();

        $this->withToken($issued->plainTextToken)
            ->getJson('/api/auth/me')
            ->assertUnauthorized()
            ->assertJsonPath('message', 'Token tidak berlaku.');

        $this->assertDatabaseMissing('personal_access_tokens', ['id' => $token->id]);
    }

    public function test_configured_proxy_controls_forwarded_ip_and_https_url_scheme(): void
    {
        $this->configureProxyContextRoute();

        $this->withServerVariables([
            'REMOTE_ADDR' => '10.0.0.1',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.20',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ])->getJson('/api/test-proxy-context')
            ->assertOk()
            ->assertExactJson([
                'ip' => '198.51.100.20',
                'url_scheme' => 'https',
            ]);
    }

    public function test_untrusted_proxy_cannot_override_forwarded_ip_or_https_scheme(): void
    {
        $this->configureProxyContextRoute();

        $this->withServerVariables([
            'REMOTE_ADDR' => '192.0.2.10',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.99',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ])->getJson('/api/test-proxy-context')
            ->assertOk()
            ->assertExactJson([
                'ip' => '192.0.2.10',
                'url_scheme' => 'http',
            ]);
    }

    public function test_untrusted_forwarded_for_cannot_rotate_otp_rate_limit_ip(): void
    {
        $this->configureProxyContextRoute();

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->withServerVariables([
                'REMOTE_ADDR' => '192.0.2.10',
                'HTTP_X_FORWARDED_FOR' => '198.51.100.' . (20 + $attempt),
                'HTTP_X_FORWARDED_PROTO' => 'https',
            ])->postJson('/api/test-proxy-context', [
                'phone' => sprintf('0812345%05d', $attempt),
            ])->assertOk();
        }

        $this->withServerVariables([
            'REMOTE_ADDR' => '192.0.2.10',
            'HTTP_X_FORWARDED_FOR' => '198.51.100.250',
            'HTTP_X_FORWARDED_PROTO' => 'https',
        ])->postJson('/api/test-proxy-context', [
            'phone' => '081234599999',
        ])->assertTooManyRequests();
    }

    private function configureProxyContextRoute(): void
    {
        config(['app.trusted_proxies' => ['10.0.0.1']]);
        TrustProxies::flushState();
        (new AppServiceProvider($this->app))->boot();

        Route::match(['GET', 'POST'], '/api/test-proxy-context', function (Request $request) {
            URL::setRequest($request);

            return response()->json([
                'ip' => $request->ip(),
                'url_scheme' => parse_url(url('/forwarded'), PHP_URL_SCHEME),
            ]);
        })->middleware('throttle:public-otp-request');
    }
}
