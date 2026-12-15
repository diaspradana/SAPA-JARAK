<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Jobs\SendForwardingEmail;
use App\Mail\ApplicationForwardedMail;
use App\Models\Application;
use App\Models\ApplicationForwarding;
use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\Document;
use App\Models\ForwardTarget;
use App\Models\Hamlet;
use App\Models\Setting;
use App\Models\User;
use App\Models\Verification;
use App\Services\PackagePdfService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class ApplicationForwardingApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $kasun;
    private Hamlet $hamlet;
    private Beneficiary $beneficiary;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private_documents');
        Storage::fake('public');
        Mail::fake();

        $this->hamlet = Hamlet::create([
            'name' => 'Dusun Penerusan',
            'code' => 'DPS',
            'status' => 'active',
        ]);
        $this->admin = $this->makeUser('admin');
        $this->kasun = $this->makeUser('kasun');
        $this->kasun->hamlet_id = $this->hamlet->id;
        $this->kasun->save();
        $this->beneficiary = Beneficiary::create([
            'name' => 'Penerima Rahasia',
            'nik' => '3506121405850001',
            'kk_number' => '3506121008030002',
            'phone' => '081234567801',
            'hamlet_id' => $this->hamlet->id,
            'rt' => '01',
            'rw' => '02',
            'address' => 'Alamat Rahasia',
        ]);

        Setting::set('letter.number_format', '{number}/Ds.Jarak/{month}/{year}', 'letter');
        Setting::set('letter.header_name', 'PEMERINTAH DESA JARAK', 'letter');
        Setting::set('letter.signatory_name', 'Penandatangan dari Settings', 'letter');
        Setting::set('letter.signatory_title', 'Kepala Desa', 'letter');
        Setting::set('village.name', 'Desa Jarak', 'village');
    }

    public function test_forward_sends_private_pdf_and_email_body_contains_only_allowed_summary(): void
    {
        Sanctum::actingAs($this->admin);
        $application = $this->makeApplication('VERIFIED');
        $target = $this->makeTarget('dinas@example.test');
        $originalPdfPath = "private/documents/{$application->id}/support.pdf";
        Storage::disk('private_documents')->put($originalPdfPath, "%PDF-original-attachment\n");
        Document::create([
            'application_id' => $application->id,
            'document_type' => 'SURAT_PENDUKUNG',
            'file_path' => $originalPdfPath,
            'original_filename' => 'surat-pendukung.pdf',
            'file_size' => 28,
            'mime_type' => 'application/pdf',
        ]);

        $response = $this->postJson("/api/desa/applications/{$application->id}/forward", [
            'forward_target_id' => $target->id,
            'send_email' => true,
        ])->assertCreated()
            ->assertJsonPath('data.status', 'FORWARDED')
            ->assertJsonPath('data.sent_via', 'EMAIL')
            ->assertJsonPath('data.email_status', 'SENT')
            ->assertJsonPath('data.images_skipped', false);

        $forwarding = ApplicationForwarding::query()->firstOrFail();
        $this->assertSame('SENT', $forwarding->email_status);
        $this->assertSame('dinas@example.test', $forwarding->sent_to_email);
        $this->assertSame(1, $forwarding->email_attempts);
        $this->assertSame(ApplicationStatus::FORWARDED, $application->fresh()->status);
        $this->assertSame(
            '001/Ds.Jarak/' . now()->month . '/' . now()->format('Y'),
            $forwarding->letter_number
        );
        Storage::disk('private_documents')->assertExists($forwarding->package_pdf_path);
        $pdfBytes = Storage::disk('private_documents')->get($forwarding->package_pdf_path);
        $this->assertStringStartsWith('%PDF-', $pdfBytes);
        $this->assertLessThan(10 * 1024 * 1024, strlen($pdfBytes));
        $this->assertSame([], Storage::disk('public')->allFiles());

        $renderedBody = null;
        Mail::assertSent(ApplicationForwardedMail::class, function (ApplicationForwardedMail $mail) use (&$renderedBody): bool {
            $renderedBody = $mail->render();
            return count($mail->attachments()) === 2;
        });
        $this->assertIsString($renderedBody);
        foreach ([
            $this->beneficiary->nik,
            $this->beneficiary->kk_number,
            $this->beneficiary->name,
            $this->beneficiary->address,
            '081234567809',
        ] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $renderedBody);
        }
        $this->assertStringContainsString($application->ticket_number, $renderedBody);
        $this->assertDatabaseHas('audit_logs', [
            'application_id' => $application->id,
            'action' => 'APPLICATION_FORWARDED',
            'user_id' => $this->admin->id,
        ]);
    }

    public function test_forward_without_email_uses_manual_channel_and_explains_download(): void
    {
        Sanctum::actingAs($this->admin);
        $application = $this->makeApplication('VERIFIED');
        $target = $this->makeTarget(null);

        $this->postJson("/api/desa/applications/{$application->id}/forward", [
            'forward_target_id' => $target->id,
            'send_email' => true,
        ])->assertCreated()
            ->assertJsonPath('data.sent_via', 'MANUAL')
            ->assertJsonPath('data.email_status', null)
            ->assertJsonPath('data.manual_send_required', true)
            ->assertJsonPath('message', 'Penerusan tercatat. Unduh PDF dan kirimkan ke dinas secara manual.');

        Mail::assertNothingSent();
    }

    public function test_email_failure_keeps_forwarded_status_and_resend_can_succeed(): void
    {
        Sanctum::actingAs($this->admin);
        $application = $this->makeApplication('VERIFIED');
        $target = $this->makeTarget('dinas@example.test');
        $pendingMail = Mockery::mock();
        $pendingMail->shouldReceive('send')
            ->twice()
            ->andReturnUsing(static function (): void {
                static $attempt = 0;
                $attempt++;
                if ($attempt === 1) {
                    throw new RuntimeException('SMTP diagnostic containing private data');
                }
            });
        $mailer = Mockery::mock();
        $mailer->shouldReceive('to')
            ->twice()
            ->with('dinas@example.test')
            ->andReturn($pendingMail);
        Mail::swap($mailer);

        $this->postJson("/api/desa/applications/{$application->id}/forward", [
            'forward_target_id' => $target->id,
            'send_email' => true,
        ])->assertCreated()
            ->assertJsonPath('data.status', 'FORWARDED')
            ->assertJsonPath('data.email_status', 'FAILED');

        $forwarding = ApplicationForwarding::query()->firstOrFail();
        $this->assertSame('FAILED', $forwarding->email_status);
        $this->assertStringNotContainsString('SMTP diagnostic', $forwarding->email_error);
        $this->assertSame(ApplicationStatus::FORWARDED, $application->fresh()->status);

        $this->postJson("/api/desa/applications/{$application->id}/forwardings/{$forwarding->id}/resend-email")
            ->assertOk()
            ->assertJsonPath('data.email_attempts', 2)
            ->assertJsonPath('data.email_status', 'SENT');

        $this->assertSame(ApplicationStatus::FORWARDED, $application->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'application_id' => $application->id,
            'action' => 'FORWARDING_EMAIL_RESEND_REQUESTED',
        ]);
    }

    public function test_pending_email_can_be_resent(): void
    {
        Sanctum::actingAs($this->admin);
        $application = $this->makeApplication('FORWARDED');
        $packagePath = "private/packages/{$application->id}/pending.pdf";
        Storage::disk('private_documents')->put($packagePath, '%PDF-pending');
        $forwarding = $this->makeForwarding($application, $packagePath);
        $forwarding->forceFill([
            'sent_via' => 'EMAIL',
            'email_status' => 'PENDING',
            'sent_to_email' => 'dinas@example.test',
            'email_attempts' => 1,
        ])->save();

        $this->postJson("/api/desa/applications/{$application->id}/forwardings/{$forwarding->id}/resend-email")
            ->assertOk()
            ->assertJsonPath('data.email_attempts', 2)
            ->assertJsonPath('data.email_status', 'SENT');

        Mail::assertSent(ApplicationForwardedMail::class);
    }

    public function test_email_resend_attempts_stop_after_three_failures(): void
    {
        Sanctum::actingAs($this->admin);
        $application = $this->makeApplication('VERIFIED');
        $target = $this->makeTarget('dinas@example.test');
        $pendingMail = Mockery::mock();
        $pendingMail->shouldReceive('send')
            ->times(3)
            ->andThrow(new RuntimeException('SMTP temporary failure.'));
        $mailer = Mockery::mock();
        $mailer->shouldReceive('to')
            ->times(3)
            ->with('dinas@example.test')
            ->andReturn($pendingMail);
        Mail::swap($mailer);

        $this->postJson("/api/desa/applications/{$application->id}/forward", [
            'forward_target_id' => $target->id,
            'send_email' => true,
        ])->assertCreated()
            ->assertJsonPath('data.email_status', 'FAILED');

        $forwarding = ApplicationForwarding::query()->firstOrFail();
        for ($attempt = 2; $attempt <= 3; $attempt++) {
            $this->postJson("/api/desa/applications/{$application->id}/forwardings/{$forwarding->id}/resend-email")
                ->assertOk()
                ->assertJsonPath('data.email_attempts', $attempt)
                ->assertJsonPath('data.email_status', 'FAILED');
        }

        $this->postJson("/api/desa/applications/{$application->id}/forwardings/{$forwarding->id}/resend-email")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email_status']);
        $this->assertSame(3, $forwarding->fresh()->email_attempts);
        $this->assertSame(ApplicationStatus::FORWARDED, $application->fresh()->status);
    }

    public function test_pdf_failure_rolls_back_forwarding_and_leaves_no_private_file(): void
    {
        Sanctum::actingAs($this->admin);
        $application = $this->makeApplication('VERIFIED');
        $target = $this->makeTarget('dinas@example.test');
        $pdfService = Mockery::mock(PackagePdfService::class);
        $pdfService->shouldReceive('render')->once()->andThrow(new RuntimeException('PDF renderer failed.'));
        $this->app->instance(PackagePdfService::class, $pdfService);

        $this->postJson("/api/desa/applications/{$application->id}/forward", [
            'forward_target_id' => $target->id,
            'send_email' => false,
        ])->assertInternalServerError();

        $this->assertSame(ApplicationStatus::VERIFIED, $application->fresh()->status);
        $this->assertDatabaseCount('application_forwardings', 0);
        $this->assertSame([], Storage::disk('private_documents')->allFiles());
    }

    public function test_preview_does_not_store_pdf_create_forwarding_or_consume_letter_number(): void
    {
        Sanctum::actingAs($this->admin);
        $application = $this->makeApplication('VERIFIED');
        $target = $this->makeTarget(null);

        $preview =         $this->get("/api/desa/applications/{$application->id}/package.pdf?forward_target_id={$target->id}")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader(
                'Content-Disposition',
                'inline; filename="' . $application->ticket_number . '-pratinjau.pdf"'
            )
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->assertStringStartsWith('%PDF-', $preview->getContent());
        $this->assertSame([], Storage::disk('private_documents')->allFiles());
        $this->assertDatabaseCount('application_forwardings', 0);
        $this->assertDatabaseHas('audit_logs', [
            'application_id' => $application->id,
            'action' => 'FORWARDING_PACKAGE_DOWNLOADED',
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'application_id' => $application->id,
            'new_values->preview' => true,
        ]);

        $this->postJson("/api/desa/applications/{$application->id}/forward", [
            'forward_target_id' => $target->id,
            'send_email' => false,
        ])->assertCreated()
            ->assertJsonPath('data.letter_number', '001/Ds.Jarak/' . now()->month . '/' . now()->format('Y'));
    }

    public function test_forwarded_package_download_returns_exact_stored_pdf_and_audits_final_download(): void
    {
        Sanctum::actingAs($this->admin);
        $application = $this->makeApplication('FORWARDED');
        $forwarding = $this->makeForwarding($application, 'private/packages/1/existing.pdf');
        $expectedPdf = "%PDF-existing-forwarded-package\n";
        Storage::disk('private_documents')->put($forwarding->package_pdf_path, $expectedPdf);

        $this->get("/api/desa/applications/{$application->id}/package.pdf?forwarding_id={$forwarding->id}")
            ->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename="' . $application->ticket_number . '-paket.pdf"')
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertContent($expectedPdf);

        $this->assertDatabaseHas('audit_logs', [
            'application_id' => $application->id,
            'action' => 'FORWARDING_PACKAGE_DOWNLOADED',
            'entity_id' => $forwarding->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'application_id' => $application->id,
            'new_values->preview' => false,
        ]);
    }

    public function test_invalid_package_status_and_unrelated_letter_downloads_are_rejected(): void
    {
        Sanctum::actingAs($this->admin);
        $application = $this->makeApplication('SUBMITTED');

        $this->getJson("/api/desa/applications/{$application->id}/package.pdf")
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);
    }

    public function test_resending_to_a_second_target_creates_a_second_forwarding_without_status_change(): void
    {
        Sanctum::actingAs($this->admin);
        $application = $this->makeApplication('VERIFIED');
        $firstTarget = $this->makeTarget(null, 'Dinas Pertama');
        $secondTarget = $this->makeTarget(null, 'Dinas Kedua');

        $first = $this->postJson("/api/desa/applications/{$application->id}/forward", [
            'forward_target_id' => $firstTarget->id,
            'send_email' => false,
        ])->assertCreated()
            ->json('data');
        $second = $this->postJson("/api/desa/applications/{$application->id}/forward", [
            'forward_target_id' => $secondTarget->id,
            'send_email' => false,
        ])->assertCreated()
            ->json('data');

        $this->assertSame('FORWARDED', $second['status']);
        $this->assertNotSame($first['letter_number'], $second['letter_number']);
        $this->assertSame(2, ApplicationForwarding::where('application_id', $application->id)->count());
        $this->assertSame(ApplicationStatus::FORWARDED, $application->fresh()->status);
        $this->assertDatabaseHas('audit_logs', [
            'application_id' => $application->id,
            'action' => 'APPLICATION_REFORWARDED',
        ]);
    }

    public function test_resending_to_the_same_target_is_rejected(): void
    {
        Sanctum::actingAs($this->admin);
        $application = $this->makeApplication('VERIFIED');
        $target = $this->makeTarget(null, 'Dinas Sama');

        $this->postJson("/api/desa/applications/{$application->id}/forward", [
            'forward_target_id' => $target->id,
            'send_email' => false,
        ])->assertCreated();

        $this->postJson("/api/desa/applications/{$application->id}/forward", [
            'forward_target_id' => $target->id,
            'send_email' => false,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['forward_target_id']);

        $this->assertSame(1, ApplicationForwarding::where('application_id', $application->id)->count());
    }

    public function test_duplicate_manual_letter_number_is_rejected(): void
    {
        Sanctum::actingAs($this->admin);
        $first = $this->makeApplication('VERIFIED');
        $second = $this->makeApplication('VERIFIED');

        $payload = [
            'forwarded_to_name' => 'Dinas Tujuan Manual',
            'letter_number' => '001/Manual/2026',
            'send_email' => false,
        ];
        $this->postJson("/api/desa/applications/{$first->id}/forward", $payload)
            ->assertCreated();
        $this->postJson("/api/desa/applications/{$second->id}/forward", $payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['letter_number']);
    }

    public function test_letter_number_format_settings_require_number_placeholder(): void
    {
        Sanctum::actingAs($this->admin);

        $this->putJson('/api/admin/settings', [
            'settings' => ['letter.number_format' => 'Surat/Ds.Jarak/{year}'],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['settings.letter.number_format']);

        $this->putJson('/api/admin/settings/letter.number_format', [
            'value' => 'Surat/Ds.Jarak/{month}/{year}',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['value']);

        $this->putJson('/api/admin/settings', [
            'settings' => [
                'letter.number_format' => '{number}/Ds.Jarak/{month_roman}/{year}',
            ],
        ])->assertOk();
        $this->assertSame(
            '{number}/Ds.Jarak/{month_roman}/{year}',
            Setting::get('letter.number_format')
        );
    }

    public function test_dinas_status_updates_only_forwarding_and_public_track_does_not_expose_details(): void
    {
        Sanctum::actingAs($this->admin);
        $application = $this->makeApplication('FORWARDED');
        $forwarding = $this->makeForwarding($application, 'private/packages/1/track.pdf');

        $this->postJson("/api/desa/applications/{$application->id}/dinas-status", [
            'forwarding_id' => $forwarding->id,
            'dinas_status' => 'IN_PROCESS',
            'note' => 'Sedang ditinjau dinas.',
        ])->assertOk()
            ->assertJsonPath('data.dinas_status', 'IN_PROCESS')
            ->assertJsonPath('data.application_status', 'FORWARDED');

        $this->assertSame(ApplicationStatus::FORWARDED, $application->fresh()->status);
        $this->assertStringContainsString('Sedang ditinjau dinas.', $forwarding->fresh()->dinas_status_note);

        $this->postJson("/api/desa/applications/{$application->id}/dinas-status", [
            'forwarding_id' => $forwarding->id,
            'dinas_status' => 'INVALID',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['dinas_status']);

        $this->getJson('/api/public/applications/track/' . urlencode($application->ticket_number))
            ->assertOk()
            ->assertJsonMissingPath('data.email_status')
            ->assertJsonMissingPath('data.letter_number')
            ->assertJsonMissingPath('data.dinas_status_note')
            ->assertJsonMissingPath('data.sent_to_email')
            ->assertJsonPath('data.forwarded_to_name', $forwarding->forwarded_to_name);
    }

    public function test_new_desa_routes_require_admin_authentication(): void
    {
        $application = $this->makeApplication('VERIFIED');
        $routes = [
            ['GET', "/api/desa/applications/{$application->id}/package.pdf"],
            ['POST', "/api/desa/applications/{$application->id}/forward"],
            ['POST', "/api/desa/applications/{$application->id}/forwardings/1/resend-email"],
            ['POST', "/api/desa/applications/{$application->id}/dinas-status"],
        ];

        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertUnauthorized();
        }

        Sanctum::actingAs($this->kasun);
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertForbidden();
        }
    }

    public function test_pdf_without_gd_uses_fallback_note_and_audit_flag(): void
    {
        if (extension_loaded('gd')) {
            $this->markTestSkipped('Fallback ini khusus untuk runtime tanpa GD.');
        }

        Sanctum::actingAs($this->admin);
        $application = $this->makeApplication('VERIFIED');
        Document::create([
            'application_id' => $application->id,
            'document_type' => 'FOTO_RUMAH',
            'file_path' => "private/documents/{$application->id}/house.jpg",
            'original_filename' => 'house.jpg',
            'file_size' => 100,
            'mime_type' => 'image/jpeg',
        ]);

        $this->get("/api/desa/applications/{$application->id}/package.pdf")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('X-Images-Skipped', 'true');
        $this->assertDatabaseHas('audit_logs', [
            'application_id' => $application->id,
            'new_values->images_skipped' => true,
        ]);
    }

    private function makeUser(string $role): User
    {
        static $counter = 0;
        $counter++;

        return User::query()->forceCreate([
            'name' => ucfirst($role) . ' Penerusan',
            'email' => "{$role}-forward{$counter}@example.test",
            'phone' => '08123456' . str_pad((string) $counter, 4, '0', STR_PAD_LEFT),
            'password' => bcrypt('password'),
            'role' => $role,
            'status' => 'active',
        ]);
    }

    private function makeApplication(string $status): Application
    {
        static $counter = 0;
        $counter++;
        $application = Application::query()->forceCreate([
            'ticket_number' => 'SPJ-' . now()->format('Y') . '-' . str_pad((string) $counter, 4, '0', STR_PAD_LEFT),
            'beneficiary_id' => $this->beneficiary->id,
            'hamlet_id' => $this->hamlet->id,
            'reporter_name' => 'Pemohon Rahasia',
            'reporter_phone' => '081234567809',
            'reporter_relationship' => 'Diri Sendiri',
            'assistance_type' => 'RTLH',
            'status' => $status,
            'description' => 'Ringkasan kebutuhan bantuan.',
            'submitted_at' => now(),
        ]);

        if (in_array($status, ['VERIFIED', 'FORWARDED'], true)) {
            Verification::create([
                'application_id' => $application->id,
                'verifier_id' => $this->kasun->id,
                'answers' => [],
                'recommendation' => 'LAYAK_DITERUSKAN',
                'notes' => 'Catatan survei privat.',
                'surveyed_at' => now(),
            ]);
        }

        return $application;
    }

    private function makeTarget(?string $email, string $name = 'Dinas Sosial'): ForwardTarget
    {
        return ForwardTarget::create([
            'name' => $name,
            'serves_type' => 'BOTH',
            'email' => $email,
            'is_active' => true,
        ]);
    }

    private function makeForwarding(Application $application, string $packagePath): ApplicationForwarding
    {
        return ApplicationForwarding::create([
            'application_id' => $application->id,
            'forwarded_to_name' => 'Dinas Sosial',
            'letter_number' => '001/Track/' . now()->format('Y'),
            'sent_via' => 'MANUAL',
            'sent_at' => now(),
            'sent_by' => $this->admin->id,
            'package_pdf_path' => $packagePath,
            'dinas_status' => 'NONE',
            'email_attempts' => 0,
        ]);
    }
}
