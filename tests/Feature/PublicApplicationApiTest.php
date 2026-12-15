<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\Document;
use App\Models\Hamlet;
use App\Models\Notification;
use App\Models\User;
use App\Services\WhatsAppNotificationService;
use Database\Seeders\DocumentRequirementSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class PublicApplicationApiTest extends TestCase
{
    use RefreshDatabase;

    private const PDF_BYTES = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF";

    private Hamlet $hamlet;
    private int $identity = 1000;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private_documents');
        config([
            'services.whatsapp.simulation' => true,
            'services.whatsapp.url' => 'https://api.fonnte.test/send',
            'services.whatsapp.token' => 'test-token',
        ]);
        $this->hamlet = Hamlet::create([
            'name' => 'Dusun Contoh',
            'code' => 'DCT',
            'status' => 'active',
        ]);
        $this->seed(DocumentRequirementSeeder::class);
    }

    public function test_form_config_returns_only_active_requirement_fields_and_validates_type(): void
    {
        $this->getJson('/api/public/form-config?type=RTLH')
            ->assertOk()
            ->assertJsonPath('data.0.document_type', 'KTP')
            ->assertJsonPath('data.2.max_files', 5);

        $response = $this->getJson('/api/public/form-config?type=DISABILITAS')->assertOk();
        $this->assertSame(
            ['KTP', 'KK', 'SURAT_DISABILITAS', 'FOTO_KONDISI'],
            array_column($response->json('data'), 'document_type')
        );
        foreach ($response->json('data') as $requirement) {
            $this->assertSame(
                ['document_type', 'label', 'is_required', 'alternative_group', 'max_files'],
                array_keys($requirement)
            );
        }

        $this->getJson('/api/public/form-config?type=INVALID')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type']);
    }

    public function test_public_hamlets_endpoint_remains_available(): void
    {
        $this->getJson('/api/public/hamlets')
            ->assertOk()
            ->assertJsonPath('data.0.name', 'Dusun Contoh');
    }

    public function test_submission_creates_private_rtlh_application_and_initial_audit(): void
    {
        $phone = $this->phone();
        $otp = $this->requestOtp($phone);
        $payload = $this->payload('RTLH', $phone, $otp, [
            'KTP' => [$this->pdf('ktp.pdf')],
            'KK' => [$this->pdf('kk.pdf')],
            'FOTO_RUMAH' => [$this->pdf('rumah.pdf')],
        ]);

        $response = $this->submitApplication($payload)
            ->assertCreated()
            ->assertJsonPath('data.status', 'SUBMITTED')
            ->assertJsonPath('data.status_label', 'Diajukan');

        $ticket = $response->json('data.ticket_number');
        $this->assertSame('SPJ-' . now()->format('Y') . '-0001', $ticket);
        $this->assertDatabaseCount('applications', 1);
        $this->assertDatabaseCount('documents', 3);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'SUBMITTED',
            'new_values->status' => 'SUBMITTED',
            'new_values->ticket_number' => $ticket,
        ]);
        $this->assertDatabaseHas('notifications', [
            'event_type' => 'APPLICATION_RECEIVED',
            'status' => 'QUEUED',
        ]);

        foreach (Document::all() as $document) {
            Storage::disk('private_documents')->assertExists($document->file_path);
            $this->assertStringStartsWith('private/documents/', $document->file_path);
        }
    }

    public function test_whatsapp_failure_does_not_fail_application_submission(): void
    {
        $phone = $this->phone();
        $payload = $this->payload('RTLH', $phone, $this->requestOtp($phone), $this->rtlhDocuments());
        config(['services.whatsapp.simulation' => false]);
        Http::fake([
            'https://api.fonnte.test/send' => Http::response(['status' => false], 500),
        ]);

        $this->submitApplication($payload)
            ->assertCreated()
            ->assertJsonPath('data.status', 'SUBMITTED');

        $this->assertDatabaseCount('applications', 1);
        $this->assertDatabaseHas('notifications', [
            'event_type' => 'APPLICATION_RECEIVED',
            'status' => 'FAILED',
        ]);
    }

    public function test_disability_submission_accepts_either_alternative_proof(): void
    {
        foreach (['SURAT_DISABILITAS', 'FOTO_KONDISI'] as $proofType) {
            $phone = $this->phone();
            $otp = $this->requestOtp($phone);
            $payload = $this->payload('DISABILITAS', $phone, $otp, [
                'KTP' => [$this->pdf('ktp.pdf')],
                'KK' => [$this->pdf('kk.pdf')],
                $proofType => [$this->pdf('bukti.pdf')],
            ]);

            $this->submitApplication($payload)->assertCreated();
        }

        $this->assertDatabaseCount('applications', 2);
    }

    public function test_disability_submission_without_either_proof_returns_indonesian_validation_error(): void
    {
        $phone = $this->phone();
        $payload = $this->payload('DISABILITAS', $phone, $this->requestOtp($phone), [
            'KTP' => [$this->pdf('ktp.pdf')],
            'KK' => [$this->pdf('kk.pdf')],
        ]);

        $this->submitApplication($payload)
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.documents.0',
                'Lampirkan minimal salah satu: Surat keterangan disabilitas atau Foto kondisi penyandang disabilitas.'
            );
        $this->assertDatabaseCount('applications', 0);
    }

    public function test_on_behalf_submission_can_omit_ktp_and_kk_and_marks_beneficiary_unregistered_without_nik(): void
    {
        $phone = $this->phone();
        $payload = $this->payload('RTLH', $phone, $this->requestOtp($phone), [
            'FOTO_RUMAH' => [$this->pdf('rumah.pdf')],
        ]);
        $payload['is_on_behalf'] = true;
        unset($payload['nik'], $payload['kk_number']);

        $this->submitApplication($payload)->assertCreated();

        $beneficiary = Beneficiary::firstOrFail();
        $this->assertNull($beneficiary->nik);
        $this->assertTrue($beneficiary->is_unregistered);
        $this->assertDatabaseCount('documents', 1);
    }

    public function test_rtlh_document_maximum_is_enforced(): void
    {
        $phone = $this->phone();
        $payload = $this->payload('RTLH', $phone, $this->requestOtp($phone), [
            'KTP' => [$this->pdf('ktp.pdf')],
            'KK' => [$this->pdf('kk.pdf')],
            'FOTO_RUMAH' => array_map(fn ($index) => $this->pdf("rumah{$index}.pdf"), range(1, 6)),
        ]);

        $this->submitApplication($payload)
            ->assertUnprocessable()
            ->assertJsonPath('errors.documents.0', 'Foto rumah: maksimal 5 berkas.');
        $this->assertDatabaseCount('applications', 0);
    }

    public function test_invalid_mime_rolls_back_rows_and_removes_previously_stored_files(): void
    {
        $phone = $this->phone();
        $payload = $this->payload('RTLH', $phone, $this->requestOtp($phone), [
            'KTP' => [$this->pdf('ktp.pdf')],
            'KK' => [$this->pdf('kk.pdf')],
            'FOTO_RUMAH' => [UploadedFile::fake()->createWithContent('malware.php', self::PDF_BYTES)],
        ]);

        $this->submitApplication($payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['file']);

        $this->assertDatabaseCount('applications', 0);
        $this->assertDatabaseCount('beneficiaries', 0);
        $this->assertDatabaseCount('documents', 0);
        $this->assertSame([], Storage::disk('private_documents')->allFiles());
    }

    public function test_one_otp_can_only_be_used_for_one_successful_submission(): void
    {
        $phone = $this->phone();
        $otp = $this->requestOtp($phone);
        $payload = $this->payload('RTLH', $phone, $otp, $this->rtlhDocuments());

        $this->submitApplication($payload)->assertCreated();
        $notification = Notification::where('event_type', 'OTP_VERIFICATION')->firstOrFail();
        $this->assertNull($notification->otp_code);

        $this->submitApplication($payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['otp_code']);
        $this->assertDatabaseCount('applications', 1);
    }

    public function test_expired_otp_is_rejected(): void
    {
        $phone = $this->phone();
        $otp = $this->requestOtp($phone);
        $payload = $this->payload('RTLH', $phone, $otp, $this->rtlhDocuments());
        $this->travel(11)->minutes();

        $this->submitApplication($payload)
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['otp_code']);
        $this->assertDatabaseCount('applications', 0);
    }

    public function test_fifth_incorrect_otp_attempt_expires_the_code(): void
    {
        $phone = $this->phone();
        $user = $this->makeUser($phone);
        Sanctum::actingAs($user);
        $this->postJson('/api/warga/phone/otp/request')->assertOk();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->postJson('/api/warga/phone/verify', ['otp_code' => '000000'])
                ->assertUnprocessable();
        }

        $notification = Notification::where('recipient_phone', $phone)
            ->where('event_type', 'OTP_VERIFICATION')
            ->firstOrFail();
        $this->assertNull($notification->otp_code);
        $this->assertNull($user->fresh()->phone_verified_at);
    }

    public function test_testing_bypass_is_rejected_outside_testing_environment(): void
    {
        $this->app->detectEnvironment(fn () => 'local');
        $phone = $this->phone();
        $payload = $this->payload('RTLH', $phone, '123456', $this->rtlhDocuments());

        try {
            $this->submitApplication($payload)
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['otp_code']);
            $this->assertDatabaseCount('applications', 0);
        } finally {
            $this->app->detectEnvironment(fn () => 'testing');
        }
    }

    public function test_simulation_flag_is_rejected_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['services.whatsapp.simulation' => true]);

        try {
            $this->expectException(\LogicException::class);
            app(WhatsAppNotificationService::class)->sendOtp($this->phone(), '123456');
        } finally {
            config(['services.whatsapp.simulation' => false]);
            $this->app->detectEnvironment(fn () => 'testing');
        }
    }

    public function test_public_otp_request_is_rate_limited_per_phone(): void
    {
        $phone = $this->phone();
        for ($attempt = 0; $attempt < 3; $attempt++) {
            $this->postJson('/api/public/otp/request', ['phone' => $phone])->assertOk();
        }
        $this->postJson('/api/public/otp/request', ['phone' => $phone])->assertTooManyRequests();
    }

    public function test_public_otp_request_is_rate_limited_per_ip(): void
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson('/api/public/otp/request', ['phone' => $this->phone()])->assertOk();
        }
        $this->postJson('/api/public/otp/request', ['phone' => $this->phone()])
            ->assertTooManyRequests();
    }

    public function test_submit_and_track_routes_are_rate_limited_per_ip(): void
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson('/api/public/applications', [])->assertUnprocessable();
        }
        $this->postJson('/api/public/applications', [])->assertTooManyRequests();

        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->getJson('/api/public/applications/track/unknown')->assertNotFound();
        }
        $this->getJson('/api/public/applications/track/unknown')->assertTooManyRequests();
    }

    public function test_track_response_is_exactly_whitelisted_and_hides_personal_data(): void
    {
        $phone = $this->phone();
        $payload = $this->payload('RTLH', $phone, $this->requestOtp($phone), $this->rtlhDocuments());
        $submitted = $this->submitApplication($payload)->assertCreated();
        $ticket = $submitted->json('data.ticket_number');
        $application = Application::where('ticket_number', $ticket)->firstOrFail();
        $submittedLog = AuditLog::where('application_id', $application->id)
            ->where('action', 'SUBMITTED')
            ->firstOrFail();

        $response = $this->getJson("/api/public/applications/track/{$ticket}")->assertOk();
        $response->assertExactJson([
            'success' => true,
            'data' => [
                'ticket_number' => $ticket,
                'assistance_type' => 'RTLH',
                'assistance_type_label' => 'Rumah Tidak Layak Huni',
                'submitted_at' => $application->submitted_at->toISOString(),
                'status' => 'SUBMITTED',
                'status_label' => 'Diajukan',
                'status_history' => [[
                    'status' => 'SUBMITTED',
                    'label' => 'Diajukan',
                    'tanggal' => $submittedLog->created_at->toISOString(),
                ]],
                'forwarded_to_name' => null,
                'forwarded_at' => null,
            ],
        ]);

        foreach ([
            'nik',
            'kk_number',
            'address',
            'reporter_name',
            'reporter_phone',
            'beneficiary',
            'documents',
            'latitude',
            'longitude',
            'needs_description',
            'assistance_details',
            'status_note',
            'audit_logs',
            'ip_address',
            'user_agent',
            'actor_name',
            'recommendation',
        ] as $forbiddenKey) {
            $response->assertJsonMissingPath("data.{$forbiddenKey}");
        }

        foreach ([
            $payload['nik'],
            $payload['kk_number'],
            $payload['address'],
            $payload['reporter_name'],
            $phone,
            $payload['needs_description'],
        ] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $response->getContent());
        }
    }

    public function test_track_returns_same_generic_404_for_missing_tickets(): void
    {
        $year = now()->format('Y');
        $first = $this->getJson("/api/public/applications/track/SPJ-{$year}-0001")->assertNotFound();
        $second = $this->getJson("/api/public/applications/track/SPJ-{$year}-9999")->assertNotFound();

        $this->assertSame($first->json(), $second->json());
        $this->assertSame('Pengajuan tidak ditemukan.', $first->json('message'));
    }

    public function test_portal_requires_verified_phone_and_only_matches_reporter_phone(): void
    {
        $phone = $this->phone();
        $otp = $this->requestOtp($phone);
        $payload = $this->payload('RTLH', $phone, $otp, $this->rtlhDocuments());
        $this->submitApplication($payload)->assertCreated();

        $user = $this->makeUser($phone);
        $user->forceFill(['nik' => $payload['nik']])->save();
        Sanctum::actingAs($user);
        $this->getJson('/api/warga/applications')->assertOk()->assertExactJson([
            'success' => true,
            'data' => [],
        ]);

        $user->forceFill(['phone_verified_at' => now()])->save();
        $otherBeneficiary = $this->makeBeneficiary($user->nik);
        $this->makeApplication($otherBeneficiary, 'SUBMITTED', 'DISABILITAS', $this->phone());

        $response = $this->getJson('/api/warga/applications')->assertOk();
        $this->assertCount(1, $response->json('data'));
        $this->assertSame(
            ['ticket_number', 'assistance_type', 'assistance_type_label', 'submitted_at', 'status', 'status_label', 'status_history', 'forwarded_to_name', 'forwarded_at'],
            array_keys($response->json('data.0'))
        );
        $response->assertJsonMissingPath('data.0.nik');
        $response->assertJsonMissingPath('data.0.audit_logs');
        $this->assertStringNotContainsString($payload['nik'], $response->getContent());
    }

    public function test_warga_can_verify_account_phone_and_cannot_reuse_consumed_otp(): void
    {
        $user = $this->makeUser($this->phone());
        Sanctum::actingAs($user);
        $request = $this->postJson('/api/warga/phone/otp/request')->assertOk();
        $otp = $request->json('simulation_otp');
        $this->assertNotEmpty($otp);

        $notification = Notification::where('recipient_phone', $user->phone)->firstOrFail();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $notification->otp_code);
        $this->assertStringNotContainsString($otp, $notification->message);

        $this->postJson('/api/warga/phone/verify', ['otp_code' => $otp])
            ->assertOk()
            ->assertJsonPath('data.phone_verified', true);
        $this->assertNotNull($user->fresh()->phone_verified_at);
        $this->assertNull($notification->fresh()->otp_code);

        $this->postJson('/api/warga/phone/verify', ['otp_code' => $otp])
            ->assertUnprocessable();
    }

    public function test_authenticated_user_resource_exposes_phone_verified_boolean_only(): void
    {
        $unverifiedUser = $this->makeUser($this->phone());
        Sanctum::actingAs($unverifiedUser);

        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.phone_verified', false)
            ->assertJsonMissingPath('data.phone_verified_at');

        $verifiedUser = $this->makeUser($this->phone());
        $verifiedUser->forceFill(['phone_verified_at' => now()])->save();
        Sanctum::actingAs($verifiedUser);

        $this->getJson('/api/auth/me')
            ->assertOk()
            ->assertJsonPath('data.phone_verified', true)
            ->assertJsonMissingPath('data.phone_verified_at');
    }

    public function test_warga_notification_response_never_contains_otp_or_message(): void
    {
        $phone = $this->phone();
        $user = $this->makeUser($phone);
        $user->forceFill(['phone_verified_at' => now()])->save();
        Notification::create([
            'recipient_phone' => $phone,
            'recipient_name' => $user->name,
            'channel' => 'WHATSAPP',
            'event_type' => 'OTP_VERIFICATION',
            'message' => 'Kode rahasia 123456',
            'status' => 'QUEUED',
            'otp_code' => hash_hmac('sha256', '123456', config('app.key')),
            'otp_expires_at' => now()->addMinutes(10),
        ]);
        Sanctum::actingAs($user);

        $response = $this->getJson('/api/warga/notifications')->assertOk();
        $response->assertExactJson([
            'success' => true,
            'data' => [[
                'id' => 1,
                'event_type' => 'OTP_VERIFICATION',
                'status' => 'QUEUED',
                'created_at' => Notification::firstOrFail()->created_at->toISOString(),
            ]],
        ]);
        $this->assertStringNotContainsString('123456', $response->getContent());
        $response->assertJsonMissingPath('data.0.message');
        $response->assertJsonMissingPath('data.0.otp_code');
        $response->assertJsonMissingPath('data.0.recipient_phone');
    }

    public function test_existing_beneficiary_is_reused_and_only_empty_fields_are_filled(): void
    {
        $nik = $this->nik();
        $beneficiary = Beneficiary::create([
            'name' => 'Nama Tersimpan',
            'nik' => $nik,
            'kk_number' => null,
            'phone' => '089900000000',
            'hamlet_id' => $this->hamlet->id,
            'rt' => '',
            'rw' => '02',
            'address' => '',
        ]);
        $phone = $this->phone();
        $payload = $this->payload('RTLH', $phone, $this->requestOtp($phone), $this->rtlhDocuments(), [
            'nik' => $nik,
            'beneficiary_name' => 'Nama Baru',
            'address' => 'Alamat Baru',
            'rt' => '03',
            'rw' => '04',
        ]);

        $this->submitApplication($payload)->assertCreated();

        $beneficiary->refresh();
        $this->assertSame('Nama Tersimpan', $beneficiary->name);
        $this->assertSame('Alamat Baru', $beneficiary->address);
        $this->assertSame('03', $beneficiary->rt);
        $this->assertSame('02', $beneficiary->rw);
        $this->assertSame('089900000000', $beneficiary->phone);
        $this->assertSame($payload['kk_number'], $beneficiary->kk_number);
        $this->assertSame($beneficiary->id, Application::firstOrFail()->beneficiary_id);
        $this->assertDatabaseCount('beneficiaries', 1);
    }

    public function test_same_nik_can_have_other_assistance_type_without_overwriting_beneficiary(): void
    {
        $nik = $this->nik();
        $beneficiary = $this->makeBeneficiary($nik);
        $this->makeApplication($beneficiary, 'SUBMITTED', 'RTLH', $this->phone());
        $phone = $this->phone();
        $payload = $this->payload('DISABILITAS', $phone, $this->requestOtp($phone), [
            'KTP' => [$this->pdf('ktp.pdf')],
            'KK' => [$this->pdf('kk.pdf')],
            'FOTO_KONDISI' => [$this->pdf('kondisi.pdf')],
        ], ['nik' => $nik, 'beneficiary_name' => 'Nama Tidak Dipakai']);

        $this->submitApplication($payload)->assertCreated();

        $this->assertDatabaseCount('beneficiaries', 1);
        $this->assertDatabaseCount('applications', 2);
        $this->assertSame('Nama Penerima', $beneficiary->fresh()->name);
        $this->assertSame($beneficiary->id, Application::latest('id')->firstOrFail()->beneficiary_id);
    }

    public function test_existing_nik_with_different_hamlet_uses_form_hamlet_and_keeps_mismatch_internal(): void
    {
        $beneficiary = $this->makeBeneficiary($this->nik());
        $registeredHamletId = $beneficiary->hamlet_id;
        $surveyHamlet = Hamlet::create([
            'name' => 'Dusun Survei',
            'code' => 'DSV',
            'status' => 'active',
        ]);
        $phone = $this->phone();
        $payload = $this->payload('RTLH', $phone, $this->requestOtp($phone), $this->rtlhDocuments(), [
            'nik' => $beneficiary->nik,
            'hamlet_id' => $surveyHamlet->id,
        ]);

        $submitted = $this->submitApplication($payload)->assertCreated();
        $ticket = $submitted->json('data.ticket_number');
        $application = Application::where('ticket_number', $ticket)->firstOrFail();

        $this->assertSame($surveyHamlet->id, $application->hamlet_id);
        $this->assertSame($registeredHamletId, $beneficiary->fresh()->hamlet_id);
        $this->assertSame(
            'Dusun berbeda dari data penerima terdaftar',
            $application->status_note
        );
        $this->assertStringNotContainsString('Dusun berbeda dari data penerima terdaftar', $submitted->getContent());

        $tracked = $this->getJson("/api/public/applications/track/{$ticket}")->assertOk();
        $this->assertSame([
            'ticket_number',
            'assistance_type',
            'assistance_type_label',
            'submitted_at',
            'status',
            'status_label',
            'status_history',
            'forwarded_to_name',
            'forwarded_at',
        ], array_keys($tracked->json('data')));
        $tracked->assertJsonMissingPath('data.status_note');
        $this->assertStringNotContainsString('Dusun berbeda dari data penerima terdaftar', $tracked->getContent());
    }

    public function test_active_duplicate_statuses_are_blocked_but_rejected_and_forwarded_are_allowed(): void
    {
        foreach ([
            ApplicationStatus::SUBMITTED->value,
            ApplicationStatus::SURVEYED->value,
            ApplicationStatus::NEEDS_COMPLETION->value,
            ApplicationStatus::VERIFIED->value,
        ] as $status) {
            $beneficiary = $this->makeBeneficiary($this->nik());
            $existing = $this->makeApplication($beneficiary, $status, 'RTLH', $this->phone());
            $phone = $this->phone();
            $payload = $this->payload('RTLH', $phone, $this->requestOtp($phone), $this->rtlhDocuments(), [
                'nik' => $beneficiary->nik,
            ]);

            $response = $this->submitApplication($payload)
                ->assertUnprocessable()
                ->assertJsonPath(
                    'errors.application.0',
                    'Sudah ada pengajuan aktif untuk penerima ini. Silakan hubungi petugas desa.'
                );
            $this->assertStringNotContainsString($existing->ticket_number, $response->getContent());
        }

        foreach ([ApplicationStatus::REJECTED->value, ApplicationStatus::FORWARDED->value] as $status) {
            $beneficiary = $this->makeBeneficiary($this->nik());
            $this->makeApplication($beneficiary, $status, 'RTLH', $this->phone());
            $phone = $this->phone();
            $payload = $this->payload('RTLH', $phone, $this->requestOtp($phone), $this->rtlhDocuments(), [
                'nik' => $beneficiary->nik,
            ]);

            $this->submitApplication($payload)->assertCreated();
        }
    }

    public function test_ticket_numbers_are_sequential_and_ignore_legacy_ticket_formats(): void
    {
        $legacy = $this->makeBeneficiary($this->nik());
        $this->makeApplication($legacy, 'REJECTED', 'RTLH', $this->phone(), '#JRK-KLS-' . now()->format('Y') . '-009');
        $firstPhone = $this->phone();
        $first = $this->payload('RTLH', $firstPhone, $this->requestOtp($firstPhone), $this->rtlhDocuments());
        $firstTicket = $this->submitApplication($first)
            ->assertCreated()
            ->json('data.ticket_number');

        $secondPhone = $this->phone();
        $second = $this->payload('RTLH', $secondPhone, $this->requestOtp($secondPhone), $this->rtlhDocuments());
        $secondTicket = $this->submitApplication($second)
            ->assertCreated()
            ->json('data.ticket_number');

        $this->assertSame('SPJ-' . now()->format('Y') . '-0001', $firstTicket);
        $this->assertSame('SPJ-' . now()->format('Y') . '-0002', $secondTicket);
    }

    private function requestOtp(string $phone): string
    {
        return (string) $this->postJson('/api/public/otp/request', ['phone' => $phone])
            ->assertOk()
            ->json('simulation_otp');
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function submitApplication(array $payload)
    {
        return $this->withHeader('Accept', 'application/json')
            ->post('/api/public/applications', $payload);
    }

    /**
     * @param array<string, array<int, UploadedFile>> $documents
     * @param array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function payload(
        string $type,
        string $phone,
        string $otp,
        array $documents,
        array $overrides = []
    ): array {
        $nik = $this->nik();
        $payload = [
            'assistance_type' => $type,
            'reporter_name' => 'Nama Pemohon Rahasia',
            'reporter_phone' => $phone,
            'reporter_relationship' => 'Diri Sendiri',
            'is_on_behalf' => false,
            'beneficiary_name' => 'Nama Penerima Rahasia',
            'nik' => $nik,
            'kk_number' => $this->kkNumber(),
            'address' => 'Alamat Penerima Rahasia',
            'rt' => '01',
            'rw' => '02',
            'hamlet_id' => $this->hamlet->id,
            'description' => 'Deskripsi pengajuan rahasia',
            'needs_description' => 'Kebutuhan pengajuan rahasia',
            'assistance_details' => ['keterangan' => 'Rincian rahasia'],
            'latitude' => '-7.1234567',
            'longitude' => '112.1234567',
            'otp_code' => $otp,
            'documents' => $documents,
        ];

        return array_replace($payload, $overrides);
    }

    /**
     * @return array<string, array<int, UploadedFile>>
     */
    private function rtlhDocuments(): array
    {
        return [
            'KTP' => [$this->pdf('ktp.pdf')],
            'KK' => [$this->pdf('kk.pdf')],
            'FOTO_RUMAH' => [$this->pdf('rumah.pdf')],
        ];
    }

    private function pdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, self::PDF_BYTES);
    }

    private function phone(): string
    {
        return '0812' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
    }

    private function nik(): string
    {
        return '350601010101' . str_pad((string) $this->identity++, 4, '0', STR_PAD_LEFT);
    }

    private function kkNumber(): string
    {
        return '350601010201' . str_pad((string) $this->identity++, 4, '0', STR_PAD_LEFT);
    }

    private function makeUser(string $phone): User
    {
        return User::query()->forceCreate([
            'name' => 'Akun Warga',
            'email' => uniqid('warga-', true) . '@example.test',
            'phone' => $phone,
            'password' => 'password',
            'role' => 'public',
            'status' => 'active',
        ]);
    }

    private function makeBeneficiary(string $nik): Beneficiary
    {
        return Beneficiary::create([
            'name' => 'Nama Penerima',
            'nik' => $nik,
            'kk_number' => $this->kkNumber(),
            'phone' => '089812345678',
            'hamlet_id' => $this->hamlet->id,
            'rt' => '01',
            'rw' => '02',
            'address' => 'Alamat Tersimpan',
        ]);
    }

    private function makeApplication(
        Beneficiary $beneficiary,
        string $status,
        string $type,
        string $reporterPhone,
        ?string $ticket = null
    ): Application {
        return Application::query()->forceCreate([
            'ticket_number' => $ticket ?? 'SPJ-' . now()->format('Y') . '-' . str_pad((string) random_int(3000, 9000), 4, '0', STR_PAD_LEFT),
            'beneficiary_id' => $beneficiary->id,
            'hamlet_id' => $beneficiary->hamlet_id,
            'reporter_name' => 'Pelapor Lama',
            'reporter_phone' => $reporterPhone,
            'reporter_relationship' => 'Diri Sendiri',
            'assistance_type' => $type,
            'status' => $status,
            'submitted_at' => now(),
        ]);
    }
}
