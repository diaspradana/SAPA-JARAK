<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PublicRoleAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_each_warga_route_allows_only_public_accounts(): void
    {
        config(['services.whatsapp.simulation' => true]);

        $routes = [
            ['GET', '/api/warga/applications', [], 200],
            ['GET', '/api/warga/notifications', [], 200],
            ['POST', '/api/warga/phone/otp/request', [], 200],
            ['POST', '/api/warga/phone/verify', ['otp_code' => '000000'], 422],
            ['PUT', '/api/warga/profile', ['name' => 'Nama Baru'], 200],
        ];

        foreach ($routes as [$method, $uri, $payload, $publicStatus]) {
            $this->app['auth']->forgetGuards();
            $this->sendJson($method, $uri, $payload)->assertUnauthorized();

            foreach (['kasun', 'admin'] as $role) {
                $this->app['auth']->forgetGuards();
                Sanctum::actingAs($this->makeUser($role));
                $this->sendJson($method, $uri, $payload)->assertForbidden();
            }

            $this->app['auth']->forgetGuards();
            Sanctum::actingAs($this->makeUser('public'));
            $this->assertSame(
                $publicStatus,
                $this->sendJson($method, $uri, $payload)->getStatusCode(),
                "{$method} {$uri} should be available to a warga account."
            );
        }
    }

    private function sendJson(string $method, string $uri, array $payload): TestResponse
    {
        if ($method === 'GET') {
            return $this->getJson($uri);
        }

        if ($method === 'POST') {
            return $this->postJson($uri, $payload);
        }

        return $this->putJson($uri, $payload);
    }

    private function makeUser(string $role): User
    {
        static $counter = 0;
        $counter++;

        return User::query()->forceCreate([
            'name' => ucfirst($role) . ' Uji',
            'phone' => sprintf('08129999%04d', $counter),
            'password' => 'secret123',
            'role' => $role,
        ]);
    }
}
