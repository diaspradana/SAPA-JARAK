<?php

namespace Tests\Feature;

use App\Models\Beneficiary;
use App\Models\Hamlet;
use App\Models\Notification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppOtpTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.whatsapp.url' => 'https://api.fonnte.test/send',
            'services.whatsapp.token' => 'test-token',
            'services.whatsapp.simulation' => false,
        ]);
    }

    public function test_live_otp_uses_fonnte_form_data_and_hides_the_code_from_the_response(): void
    {
        Http::fake([
            'https://api.fonnte.test/send' => Http::response(['status' => true], 200),
        ]);

        $response = $this->postJson('/api/public/otp/request', [
            'phone' => '081234567890',
            'name' => 'Warga Jarak',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('simulated', false)
            ->assertJsonMissingPath('simulation_otp');

        Http::assertSent(function (ClientRequest $request): bool {
            $body = $request->body();

            return $request->method() === 'POST'
                && $request->url() === 'https://api.fonnte.test/send'
                && $request->hasHeader('Authorization', 'test-token')
                && $request->isMultipart()
                && str_contains($body, 'name="target"')
                && str_contains($body, '081234567890')
                && str_contains($body, 'name="countryCode"')
                && str_contains($body, '62');
        });

        $this->assertDatabaseHas('notifications', [
            'recipient_phone' => '081234567890',
            'event_type' => 'OTP_VERIFICATION',
            'status' => 'SENT',
        ]);
    }

    public function test_provider_rejection_returns_an_error_and_does_not_mark_the_otp_sent(): void
    {
        Http::fake([
            'https://api.fonnte.test/send' => Http::response([
                'status' => false,
                'reason' => 'device disconnected',
            ], 200),
        ]);

        $this->postJson('/api/public/otp/request', [
            'phone' => '081234567890',
            'name' => 'Warga Jarak',
        ])->assertStatus(502)
            ->assertJsonPath('success', false)
            ->assertJsonMissingPath('simulation_otp');

        $notification = Notification::firstOrFail();
        $this->assertSame('FAILED', $notification->status);
        $this->assertNull($notification->sent_at);
    }

    public function test_local_simulation_is_explicit_and_never_calls_the_provider(): void
    {
        config(['services.whatsapp.simulation' => true]);
        Http::fake();

        $response = $this->postJson('/api/public/otp/request', [
            'phone' => '081234567890',
            'name' => 'Warga Jarak',
        ]);

        $response->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('simulated', true)
            ->assertJsonPath('message', 'Mode simulasi aktif; tidak ada pesan yang dikirim ke WhatsApp.')
            ->assertJsonStructure(['simulation_otp']);

        $notification = Notification::firstOrFail();
        $this->assertSame('QUEUED', $notification->status);
        $this->assertNull($notification->sent_at);
        Http::assertNothingSent();
    }

    public function test_failed_otp_notification_cannot_authorize_an_application(): void
    {
        $hamlet = Hamlet::create([
            'name' => 'Dusun Jarak Lor',
            'code' => 'JL',
            'status' => 'active',
        ]);
        Beneficiary::create([
            'name' => 'Warga Lama',
            'hamlet_id' => $hamlet->id,
            'rt' => '01',
            'rw' => '01',
            'address' => 'Jalan Desa',
        ]);
        Notification::create([
            'recipient_phone' => '081234567890',
            'event_type' => 'OTP_VERIFICATION',
            'message' => 'OTP test',
            'status' => 'FAILED',
            'otp_code' => '654321',
            'otp_expires_at' => now()->addMinutes(10),
        ]);

        $this->postJson('/api/public/applications', [
            'beneficiary_name' => 'Penerima Bantuan',
            'hamlet_id' => $hamlet->id,
            'rt' => '01',
            'rw' => '01',
            'address' => 'Alamat rumah',
            'assistance_type' => 'RTLH',
            'reporter_phone' => '081234567890',
            'description' => 'Atap rumah bocor dan dinding sudah lapuk.',
            'assistance_details' => ['damaged_components' => ['atap']],
            'otp' => '654321',
        ])->assertUnprocessable()
            ->assertJsonPath('message', 'Kode OTP tidak valid atau telah kedaluwarsa.');

        $this->assertDatabaseCount('applications', 0);
    }
}
