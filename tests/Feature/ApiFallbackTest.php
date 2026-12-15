<?php

namespace Tests\Feature;

use Tests\TestCase;

class ApiFallbackTest extends TestCase
{
    public function test_unknown_api_path_returns_generic_json_404_with_security_headers(): void
    {
        $this->getJson('/api/not-a-route')
            ->assertNotFound()
            ->assertExactJson([
                'success' => false,
                'message' => 'Tidak ditemukan',
            ])
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Content-Security-Policy', "frame-ancestors 'none'")
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
    }

    public function test_method_not_allowed_on_registered_api_path_remains_405(): void
    {
        $this->getJson('/api/public/otp/request')->assertStatus(405);
    }

    public function test_valid_api_preflight_keeps_cors_headers(): void
    {
        config(['cors.allowed_origins' => ['http://localhost:3000']]);

        $this->withHeaders([
            'Origin' => 'http://localhost:3000',
            'Access-Control-Request-Method' => 'POST',
            'Access-Control-Request-Headers' => 'content-type',
        ])->options('/api/public/otp/request')
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', 'http://localhost:3000')
            ->assertHeader('Access-Control-Allow-Methods');
    }
}
