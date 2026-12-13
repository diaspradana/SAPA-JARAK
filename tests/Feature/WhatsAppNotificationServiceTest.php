<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\Beneficiary;
use App\Models\Hamlet;
use App\Models\Notification;
use App\Models\User;
use App\Models\Verification;
use App\Services\DesaVerificationService;
use App\Services\WhatsAppNotificationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WhatsAppNotificationServiceTest extends TestCase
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

    public function test_application_event_templates_contain_only_ticket_type_status_and_agency(): void
    {
        Http::fake([
            'https://api.fonnte.test/send' => Http::response(['status' => true], 200),
        ]);
        $application = $this->makeApplication();
        $service = app(WhatsAppNotificationService::class);

        $service->notifyApplicationReceived($application);
        $service->notifyApplicationReturned($application);
        $service->notifyApplicationRejected($application);
        $service->notifyApplicationVerified($application);
        $service->notifyApplicationForwarded($application, 'Dinas Sosial');

        $notifications = Notification::query()->orderBy('id')->get();
        $this->assertSame([
            'APPLICATION_RECEIVED',
            'APPLICATION_RETURNED',
            'APPLICATION_REJECTED',
            'APPLICATION_VERIFIED',
            'APPLICATION_FORWARDED',
        ], $notifications->pluck('event_type')->all());

        foreach ($notifications as $notification) {
            $this->assertSame('SENT', $notification->status);
            $this->assertStringContainsString($application->ticket_number, $notification->message);
            $this->assertStringNotContainsString('Nama Penerima Rahasia', $notification->message);
            $this->assertStringNotContainsString('3506121405850001', $notification->message);
            $this->assertStringNotContainsString('3506121008030002', $notification->message);
            $this->assertStringNotContainsString('Alamat Rahasia', $notification->message);
        }

        $this->assertStringContainsString('Dinas Sosial', $notifications->last()->message);
        Http::assertSentCount(5);
    }

    public function test_gateway_failure_is_recorded_without_blocking_a_verification_transition(): void
    {
        Http::fake([
            'https://api.fonnte.test/send' => Http::response(['status' => false], 503),
        ]);
        $application = $this->makeApplication('SURVEYED');
        $kasun = User::query()->forceCreate([
            'name' => 'Kasun Uji',
            'phone' => '081234567801',
            'password' => bcrypt('secret123'),
            'role' => 'kasun',
            'status' => 'active',
        ]);
        $admin = User::query()->forceCreate([
            'name' => 'Admin Uji',
            'phone' => '081234567802',
            'password' => bcrypt('secret123'),
            'role' => 'admin',
            'status' => 'active',
        ]);
        Verification::create([
            'application_id' => $application->id,
            'verifier_id' => $kasun->id,
            'recommendation' => 'LAYAK_DITERUSKAN',
            'surveyed_at' => now(),
        ]);

        $updated = app(DesaVerificationService::class)->verify(
            $application,
            $admin,
            ['decision' => 'approve', 'note' => null]
        );

        $this->assertSame(ApplicationStatus::VERIFIED, $updated->status);
        $notification = Notification::where('event_type', 'APPLICATION_VERIFIED')->firstOrFail();
        $this->assertSame('FAILED', $notification->status);
        $this->assertSame('gateway_rejected', $notification->failure_reason);
        $this->assertStringNotContainsString('Nama Penerima Rahasia', $notification->message);
        $this->assertStringNotContainsString('3506121405850001', $notification->message);
    }

    private function makeApplication(string $status = 'SUBMITTED'): Application
    {
        $hamlet = Hamlet::create([
            'name' => 'Dusun Uji',
            'code' => 'DGU',
            'status' => 'active',
        ]);
        $beneficiary = Beneficiary::create([
            'name' => 'Nama Penerima Rahasia',
            'nik' => '3506121405850001',
            'kk_number' => '3506121008030002',
            'phone' => '081234567809',
            'hamlet_id' => $hamlet->id,
            'address' => 'Alamat Rahasia',
        ]);

        return Application::query()->forceCreate([
            'ticket_number' => 'SPJ-2026-0099',
            'beneficiary_id' => $beneficiary->id,
            'hamlet_id' => $hamlet->id,
            'reporter_name' => 'Pelapor Rahasia',
            'reporter_phone' => '081234567809',
            'assistance_type' => 'RTLH',
            'status' => $status,
            'submitted_at' => now(),
        ]);
    }
}
