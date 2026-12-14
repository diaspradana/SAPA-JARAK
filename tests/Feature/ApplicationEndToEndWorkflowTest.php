<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Mail\ApplicationForwardedMail;
use App\Models\Application;
use App\Models\ApplicationForwarding;
use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\Document;
use App\Models\ForwardTarget;
use App\Models\Hamlet;
use App\Models\Setting;
use App\Models\SurveyCriterion;
use App\Models\User;
use Database\Seeders\DocumentRequirementSeeder;
use Database\Seeders\SurveyCriterionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class ApplicationEndToEndWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private const PDF_BYTES = "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF";

    private Hamlet $hamlet;

    private User $admin;

    private User $kasun;

    private int $identity = 1;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private_documents');
        Storage::fake('public');
        Mail::fake();
        Http::fake();
        config([
            'services.whatsapp.simulation' => true,
            'services.whatsapp.url' => 'https://api.fonnte.test/send',
            'services.whatsapp.token' => 'test-token',
        ]);

        $this->hamlet = $this->makeHamlet('Dusun Uji', 'UJI');
        $this->admin = $this->makeUser('admin');
        $this->kasun = $this->makeUser('kasun', $this->hamlet);
        $this->seed([
            DocumentRequirementSeeder::class,
            SurveyCriterionSeeder::class,
        ]);
        Setting::set('letter.number_format', '{number}/Ds.Jarak/{month}/{year}', 'letter');
    }

    public function test_rtlh_public_submission_runs_through_survey_verification_forwarding_dinas_status_and_tracking(): void
    {
        [$application, $submission] = $this->submitPublicApplication(
            'RTLH',
            $this->rtlhDocuments()
        );
        $submission->assertCreated()
            ->assertExactJson([
                'success' => true,
                'data' => [
                    'ticket_number' => $application->ticket_number,
                    'status' => 'SUBMITTED',
                    'status_label' => 'Diajukan',
                ],
            ]);

        Sanctum::actingAs($this->kasun);
        $this->getJson("/api/kasun/applications/{$application->id}")
            ->assertOk()
            ->assertJsonPath('data.ticket_number', $application->ticket_number);
        $this->submitSurvey($application, 'LAYAK_DITERUSKAN', [
            'answers' => $this->answersFor('RTLH'),
        ], [$this->image('foto-lapangan-rtlh.png')])->assertOk()
            ->assertJsonPath('data.status', 'SURVEYED');

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/desa/applications/{$application->id}/verify", [
            'decision' => 'approve',
            'note' => 'Hasil survei disetujui.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'VERIFIED');

        $target = $this->makeTarget('Dinas Sosial', 'dinas-rtlh@example.test');
        $forwardResponse = $this->postJson("/api/desa/applications/{$application->id}/forward", [
            'forward_target_id' => $target->id,
            'send_email' => true,
        ])->assertCreated()
            ->assertJsonPath('data.status', 'FORWARDED')
            ->assertJsonPath('data.sent_via', 'EMAIL')
            ->assertJsonPath('data.email_status', 'SENT');
        $forwardingId = (int) $forwardResponse->json('data.forwarding_id');

        Mail::assertSent(ApplicationForwardedMail::class);
        $document = Document::query()
            ->where('application_id', $application->id)
            ->where('document_type', 'KTP')
            ->firstOrFail();
        $this->get("/api/desa/documents/{$document->id}")->assertOk();
        $this->assertDatabaseHas('audit_logs', [
            'application_id' => $application->id,
            'user_id' => $this->admin->id,
            'action' => 'DOCUMENT_DOWNLOADED',
            'entity_id' => $document->id,
        ]);

        $this->get("/api/desa/applications/{$application->id}/package.pdf?forwarding_id={$forwardingId}")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
        $this->assertDatabaseHas('audit_logs', [
            'application_id' => $application->id,
            'user_id' => $this->admin->id,
            'action' => 'FORWARDING_PACKAGE_DOWNLOADED',
            'entity_id' => $forwardingId,
            'new_values->preview' => false,
        ]);

        $this->postJson("/api/desa/applications/{$application->id}/dinas-status", [
            'forwarding_id' => $forwardingId,
            'dinas_status' => 'IN_PROCESS',
            'note' => 'Sedang ditinjau dinas.',
        ])->assertOk()
            ->assertJsonPath('data.dinas_status', 'IN_PROCESS')
            ->assertJsonPath('data.application_status', 'FORWARDED');

        $track = $this->getJson("/api/public/applications/track/{$application->ticket_number}")
            ->assertOk()
            ->assertJsonPath('data.status', 'FORWARDED')
            ->assertJsonPath('data.forwarded_to_name', 'Dinas Sosial');
        $track->assertJsonMissingPath('data.dinas_status')
            ->assertJsonMissingPath('data.dinas_status_note')
            ->assertJsonMissingPath('data.sent_to_email')
            ->assertJsonMissingPath('data.letter_number');
        $this->assertPublicResponseIsPrivate($track, $this->privateApplicationValues($application));
    }

    public function test_disability_photo_condition_alternative_runs_through_the_full_workflow(): void
    {
        [$application, $submission] = $this->submitPublicApplication(
            'DISABILITAS',
            [
                'KTP' => [$this->pdf('ktp-disabilitas.pdf')],
                'KK' => [$this->pdf('kk-disabilitas.pdf')],
                'FOTO_KONDISI' => [$this->image('foto-kondisi.png')],
            ]
        );
        $submission->assertCreated();
        $this->assertDatabaseHas('documents', [
            'application_id' => $application->id,
            'document_type' => 'FOTO_KONDISI',
        ]);
        $this->assertDatabaseMissing('documents', [
            'application_id' => $application->id,
            'document_type' => 'SURAT_DISABILITAS',
        ]);

        Sanctum::actingAs($this->kasun);
        $this->submitSurvey($application, 'LAYAK_DITERUSKAN', [
            'answers' => $this->answersFor('DISABILITAS'),
        ], [$this->image('survei-disabilitas.png')])->assertOk()
            ->assertJsonPath('data.status', 'SURVEYED');

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/desa/applications/{$application->id}/verify", [
            'decision' => 'approve',
        ])->assertOk()
            ->assertJsonPath('data.status', 'VERIFIED');

        $target = $this->makeTarget('Dinas Sosial', 'dinas-disabilitas@example.test');
        $forwarding = $this->postJson("/api/desa/applications/{$application->id}/forward", [
            'forward_target_id' => $target->id,
            'send_email' => true,
        ])->assertCreated()
            ->assertJsonPath('data.status', 'FORWARDED')
            ->assertJsonPath('data.email_status', 'SENT');
        $forwardingId = (int) $forwarding->json('data.forwarding_id');

        $this->postJson("/api/desa/applications/{$application->id}/dinas-status", [
            'forwarding_id' => $forwardingId,
            'dinas_status' => 'RECEIVED',
        ])->assertOk();

        $this->getJson("/api/public/applications/track/{$application->ticket_number}")
            ->assertOk()
            ->assertJsonPath('data.assistance_type', 'DISABILITAS')
            ->assertJsonPath('data.status', 'FORWARDED')
            ->assertJsonPath('data.forwarded_to_name', 'Dinas Sosial');
    }

    public function test_returned_application_is_completed_resurveyed_and_forwarded(): void
    {
        [$application, $submission] = $this->submitPublicApplication(
            'RTLH',
            ['FOTO_RUMAH' => [$this->pdf('rumah-atas-nama-orang-lain.pdf')]],
            [
                'is_on_behalf' => true,
                'reporter_relationship' => 'Anak',
                'nik' => null,
                'kk_number' => null,
            ]
        );
        $submission->assertCreated();

        Sanctum::actingAs($this->kasun);
        $this->submitSurvey($application, 'PERLU_DILENGKAPI', [
            'status_note' => 'Mohon lengkapi identitas penerima.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'NEEDS_COMPLETION');

        $this->post("/api/kasun/applications/{$application->id}/complete-data", [
            'nik' => $this->nextNik(),
            'kk_number' => $this->nextKkNumber(),
            'phone' => '081234567801',
            'documents' => [
                'KTP' => [$this->pdf('ktp-lengkap.pdf')],
                'KK' => [$this->pdf('kk-lengkap.pdf')],
            ],
        ])->assertOk()
            ->assertJsonPath('data.status', 'SUBMITTED');

        $this->submitSurvey($application, 'LAYAK_DITERUSKAN', [], [
            $this->image('foto-lapangan-setelah-lengkap.png'),
        ])->assertOk()
            ->assertJsonPath('data.status', 'SURVEYED');

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/desa/applications/{$application->id}/verify", [
            'decision' => 'approve',
        ])->assertOk()
            ->assertJsonPath('data.status', 'VERIFIED');
        $target = $this->makeTarget('Dinas Sosial', null);
        $this->postJson("/api/desa/applications/{$application->id}/forward", [
            'forward_target_id' => $target->id,
            'send_email' => false,
        ])->assertCreated()
            ->assertJsonPath('data.sent_via', 'MANUAL')
            ->assertJsonPath('data.status', 'FORWARDED');

        $track = $this->getJson("/api/public/applications/track/{$application->ticket_number}")
            ->assertOk()
            ->assertJsonPath('data.status', 'FORWARDED');
        $track->assertJsonMissingPath('data.beneficiary')
            ->assertJsonMissingPath('data.status_note');
        $this->assertPublicResponseIsPrivate($track, $this->privateApplicationValues($application));
        Mail::assertNothingSent();
    }

    public function test_rejected_application_stays_rejected_and_cannot_be_forwarded(): void
    {
        [$application] = $this->submitPublicApplication('RTLH', $this->rtlhDocuments());

        Sanctum::actingAs($this->kasun);
        $this->submitSurvey($application, 'TIDAK_LAYAK')->assertOk()
            ->assertJsonPath('data.status', 'SURVEYED');

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/desa/applications/{$application->id}/verify", [
            'decision' => 'reject',
            'note' => 'Pengajuan tidak memenuhi persyaratan.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'REJECTED');

        $this->postJson("/api/desa/applications/{$application->id}/forward", [
            'forwarded_to_name' => 'Dinas Sosial',
            'send_email' => false,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        $track = $this->getJson("/api/public/applications/track/{$application->ticket_number}")
            ->assertOk()
            ->assertJsonPath('data.status', 'REJECTED');
        $this->assertPublicResponseIsPrivate($track, $this->privateApplicationValues($application));
        $this->assertSame(ApplicationStatus::REJECTED, $application->fresh()->status);
    }

    public function test_manual_forward_to_another_agency_updates_tracking_and_rejects_the_same_agency(): void
    {
        [$application] = $this->submitPublicApplication('RTLH', $this->rtlhDocuments());
        $this->moveApplicationToVerified($application);

        Sanctum::actingAs($this->admin);
        $firstTarget = $this->makeTarget('Dinas Pertama', null);
        $first = $this->postJson("/api/desa/applications/{$application->id}/forward", [
            'forward_target_id' => $firstTarget->id,
            'send_email' => false,
        ])->assertCreated()
            ->assertJsonPath('data.sent_via', 'MANUAL')
            ->assertJsonPath('data.status', 'FORWARDED')
            ->json('data');

        $this->postJson("/api/desa/applications/{$application->id}/forward", [
            'forward_target_id' => $firstTarget->id,
            'send_email' => false,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['forward_target_id']);

        $secondTarget = $this->makeTarget('Dinas Kedua', null);
        $second = $this->postJson("/api/desa/applications/{$application->id}/forward", [
            'forward_target_id' => $secondTarget->id,
            'send_email' => false,
        ])->assertCreated()
            ->assertJsonPath('data.sent_via', 'MANUAL')
            ->assertJsonPath('data.status', 'FORWARDED')
            ->json('data');

        $this->postJson("/api/desa/applications/{$application->id}/dinas-status", [
            'forwarding_id' => $second['forwarding_id'],
            'dinas_status' => 'APPROVED',
            'note' => 'Disetujui oleh dinas tujuan.',
        ])->assertOk()
            ->assertJsonPath('data.dinas_status', 'APPROVED');

        $this->assertNotSame($first['forwarding_id'], $second['forwarding_id']);
        $this->assertSame(2, ApplicationForwarding::query()
            ->where('application_id', $application->id)
            ->count());
        $this->assertSame(ApplicationStatus::FORWARDED, $application->fresh()->status);
        $this->getJson("/api/public/applications/track/{$application->ticket_number}")
            ->assertOk()
            ->assertJsonPath('data.forwarded_to_name', 'Dinas Kedua')
            ->assertJsonMissingPath('data.dinas_status')
            ->assertJsonMissingPath('data.dinas_status_note');
    }

    public function test_failed_forward_email_can_be_resent_without_failing_the_application_flow(): void
    {
        [$application] = $this->submitPublicApplication('RTLH', $this->rtlhDocuments());
        $this->moveApplicationToVerified($application);

        $pendingMail = Mockery::mock();
        $pendingMail->shouldReceive('send')
            ->twice()
            ->andReturnUsing(static function (): void {
                static $attempt = 0;
                $attempt++;
                if ($attempt === 1) {
                    throw new RuntimeException('Sensitif: diagnostic SMTP dan alamat berkas.');
                }
            });
        $mailer = Mockery::mock();
        $mailer->shouldReceive('to')
            ->twice()
            ->with('dinas-retry@example.test')
            ->andReturn($pendingMail);
        Mail::swap($mailer);

        Sanctum::actingAs($this->admin);
        $target = $this->makeTarget('Dinas Tujuan Retry', 'dinas-retry@example.test');
        $forward = $this->postJson("/api/desa/applications/{$application->id}/forward", [
            'forward_target_id' => $target->id,
            'send_email' => true,
        ])->assertCreated()
            ->assertJsonPath('data.status', 'FORWARDED')
            ->assertJsonPath('data.email_status', 'FAILED');
        $forwardingId = (int) $forward->json('data.forwarding_id');

        $this->assertSame(ApplicationStatus::FORWARDED, $application->fresh()->status);
        $this->postJson("/api/desa/applications/{$application->id}/forwardings/{$forwardingId}/resend-email")
            ->assertOk()
            ->assertJsonPath('data.email_status', 'SENT')
            ->assertJsonPath('data.email_attempts', 2)
            ->assertDontSee('diagnostic SMTP');
        $this->assertSame(ApplicationStatus::FORWARDED, $application->fresh()->status);
        $this->getJson("/api/public/applications/track/{$application->ticket_number}")
            ->assertOk()
            ->assertJsonPath('data.status', 'FORWARDED')
            ->assertJsonMissingPath('data.email_status')
            ->assertJsonMissingPath('data.sent_to_email');
    }

    public function test_all_kasun_and_desa_routes_reject_guests_and_wrong_roles(): void
    {
        $routes = collect(Route::getRoutes())
            ->filter(fn (RoutingRoute $route): bool =>
                str_starts_with($route->uri(), 'api/kasun/')
                || str_starts_with($route->uri(), 'api/desa/')
            )
            ->values();
        $this->assertNotEmpty($routes);

        foreach ($routes as $route) {
            $method = collect($route->methods())
                ->first(fn (string $method): bool => !in_array($method, ['HEAD', 'OPTIONS'], true));
            if ($method === null) {
                continue;
            }

            $uri = preg_replace('/\{[^}]+\??\}/', '99999999', $route->uri());
            $this->json($method, '/' . $uri)->assertUnauthorized();
        }

        $citizen = $this->makeUser('public');
        Sanctum::actingAs($citizen);
        foreach ($routes->filter(fn (RoutingRoute $route): bool =>
            str_starts_with($route->uri(), 'api/kasun/')
        ) as $route) {
            $method = collect($route->methods())
                ->first(fn (string $method): bool => !in_array($method, ['HEAD', 'OPTIONS'], true));
            if ($method === null) {
                continue;
            }

            $uri = preg_replace('/\{[^}]+\??\}/', '99999999', $route->uri());
            $response = $this->json($method, '/' . $uri);
            $this->assertSame(
                403,
                $response->status(),
                "{$method} /{$uri} did not reject a wrong role: {$response->getContent()}"
            );
        }

        Sanctum::actingAs($this->kasun);
        foreach ($routes->filter(fn (RoutingRoute $route): bool =>
            str_starts_with($route->uri(), 'api/desa/')
        ) as $route) {
            $method = collect($route->methods())
                ->first(fn (string $method): bool => !in_array($method, ['HEAD', 'OPTIONS'], true));
            if ($method === null) {
                continue;
            }

            $uri = preg_replace('/\{[^}]+\??\}/', '99999999', $route->uri());
            $response = $this->json($method, '/' . $uri);
            $this->assertSame(
                403,
                $response->status(),
                "{$method} /{$uri} did not reject a wrong role: {$response->getContent()}"
            );
        }
    }

    public function test_kasun_cannot_access_another_hamlets_detail_document_survey_or_completion(): void
    {
        $otherHamlet = $this->makeHamlet('Dusun Lain', 'LAIN');
        $beneficiary = Beneficiary::create([
            'name' => 'Penerima Dusun Lain',
            'hamlet_id' => $otherHamlet->id,
            'address' => 'Alamat Dusun Lain',
        ]);
        $surveyApplication = $this->makeApplication($beneficiary, $otherHamlet, 'SUBMITTED');
        $completionApplication = $this->makeApplication($beneficiary, $otherHamlet, 'NEEDS_COMPLETION');
        $document = Document::create([
            'application_id' => $surveyApplication->id,
            'document_type' => 'KTP',
            'file_path' => "private/documents/{$surveyApplication->id}/ktp.pdf",
            'original_filename' => 'ktp.pdf',
            'file_size' => strlen(self::PDF_BYTES),
            'mime_type' => 'application/pdf',
            'uploaded_by' => $this->kasun->id,
        ]);
        Storage::disk('private_documents')->put($document->file_path, self::PDF_BYTES);
        Sanctum::actingAs($this->kasun);

        $this->getJson("/api/kasun/applications/{$surveyApplication->id}")->assertForbidden();
        $this->get("/api/kasun/documents/{$document->id}")->assertForbidden();
        $this->postJson("/api/kasun/applications/{$surveyApplication->id}/survey", [
            'recommendation' => 'TIDAK_LAYAK',
            'answers' => [],
            'notes' => 'Uji akses dusun lain.',
        ])->assertForbidden();
        $this->postJson("/api/kasun/applications/{$completionApplication->id}/complete-data", [
            'nik' => $this->nextNik(),
        ])->assertForbidden();
    }

    public function test_public_endpoints_and_public_storage_never_expose_private_application_data(): void
    {
        $phone = $this->phone();
        $hamlets = $this->getJson('/api/public/hamlets')->assertOk();
        $formConfig = $this->getJson('/api/public/form-config?type=DISABILITAS')->assertOk();
        $otpResponse = $this->postJson('/api/public/otp/request', [
            'phone' => $phone,
            'name' => 'Nama Pemohon Rahasia',
        ])->assertOk();
        $otp = (string) $otpResponse->json('simulation_otp');
        $this->assertMatchesRegularExpression('/^\d{6}$/', $otp);

        [$application, $submission] = $this->submitPublicApplication(
            'DISABILITAS',
            [
                'KTP' => [$this->pdf('ktp-privasi.pdf')],
                'KK' => [$this->pdf('kk-privasi.pdf')],
                'FOTO_KONDISI' => [$this->image('kondisi-privasi.png')],
            ],
            ['reporter_phone' => $phone],
            $otp
        );
        $submission->assertCreated()
            ->assertExactJson([
                'success' => true,
                'data' => [
                    'ticket_number' => $application->ticket_number,
                    'status' => 'SUBMITTED',
                    'status_label' => 'Diajukan',
                ],
            ]);

        $track = $this->getJson("/api/public/applications/track/{$application->ticket_number}")
            ->assertOk();
        $privateValues = $this->privateApplicationValues($application);
        foreach ([$hamlets, $formConfig, $otpResponse, $submission, $track] as $response) {
            $this->assertPublicResponseIsPrivate($response, $privateValues);
        }

        $document = Document::query()
            ->where('application_id', $application->id)
            ->where('document_type', 'KTP')
            ->firstOrFail();
        $this->get("/api/kasun/documents/{$document->id}")->assertUnauthorized();
        $this->get("/api/desa/documents/{$document->id}")->assertUnauthorized();
        $publicStorageResponse = $this->get('/storage/' . $document->file_path)
            ->assertOk();
        $this->assertStringNotContainsString('%PDF-', $publicStorageResponse->getContent());
        $this->assertStringNotContainsString(
            (string) $application->beneficiary->nik,
            $publicStorageResponse->getContent()
        );
        Http::assertNothingSent();
    }

    /**
     * @param array<string, array<int, UploadedFile>> $documents
     * @param array<string, mixed> $overrides
     * @return array{0: Application, 1: \Illuminate\Testing\TestResponse}
     */
    private function submitPublicApplication(
        string $type,
        array $documents,
        array $overrides = [],
        ?string $otp = null
    ): array {
        $phone = (string) ($overrides['reporter_phone'] ?? $this->phone());
        $otp ??= (string) $this->postJson('/api/public/otp/request', [
            'phone' => $phone,
        ])->assertOk()->json('simulation_otp');
        $identity = $this->identity++;
        $payload = array_replace([
            'assistance_type' => $type,
            'reporter_name' => 'Nama Pemohon Rahasia',
            'reporter_phone' => $phone,
            'reporter_relationship' => 'Diri Sendiri',
            'is_on_behalf' => false,
            'beneficiary_name' => 'Nama Penerima Rahasia',
            'nik' => '350612140585' . str_pad((string) $identity, 4, '0', STR_PAD_LEFT),
            'kk_number' => '350612100803' . str_pad((string) $identity, 4, '0', STR_PAD_LEFT),
            'address' => 'Alamat Pribadi Rahasia',
            'rt' => '01',
            'rw' => '02',
            'hamlet_id' => $this->hamlet->id,
            'description' => 'Deskripsi kebutuhan rahasia',
            'needs_description' => 'Rincian kebutuhan rahasia',
            'otp_code' => $otp,
            'documents' => $documents,
        ], $overrides);

        $response = $this->withHeader('Accept', 'application/json')
            ->post('/api/public/applications', $payload);
        $response->assertCreated();
        $application = Application::query()
            ->where('ticket_number', $response->json('data.ticket_number'))
            ->firstOrFail();

        return [$application, $response];
    }

    /**
     * @param array<string, mixed> $overrides
     * @param list<UploadedFile> $photos
     */
    private function submitSurvey(
        Application $application,
        string $recommendation,
        array $overrides = [],
        array $photos = []
    ): \Illuminate\Testing\TestResponse {
        $payload = array_replace([
            'recommendation' => $recommendation,
            'answers' => [],
            'notes' => 'Catatan survei uji.',
        ], $overrides);
        if ($photos !== []) {
            $payload['photos'] = $photos;
        }

        return $this->withHeader('Accept', 'application/json')
            ->post("/api/kasun/applications/{$application->id}/survey", $payload);
    }

    private function moveApplicationToVerified(Application $application): void
    {
        Sanctum::actingAs($this->kasun);
        $this->submitSurvey($application, 'LAYAK_DITERUSKAN', [
            'answers' => $this->answersFor('RTLH'),
        ], [$this->image('foto-lapangan.png')])->assertOk()
            ->assertJsonPath('data.status', 'SURVEYED');

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/desa/applications/{$application->id}/verify", [
            'decision' => 'approve',
        ])->assertOk()
            ->assertJsonPath('data.status', 'VERIFIED');
    }

    /**
     * @return array<string, mixed>
     */
    private function answersFor(string $type): array
    {
        $criteria = SurveyCriterion::active()->forType($type)->get();
        $answers = [];
        foreach ($criteria as $criterion) {
            $answers[(string) $criterion->id] = match ($criterion->input_type->value) {
                'boolean' => true,
                'select' => $criterion->options[0],
                'text' => 'Jawaban survei.',
            };
        }

        return $answers;
    }

    private function makeHamlet(string $name, string $code): Hamlet
    {
        return Hamlet::create([
            'name' => $name,
            'code' => $code,
            'status' => 'active',
        ]);
    }

    private function makeUser(string $role, ?Hamlet $hamlet = null): User
    {
        $identity = $this->identity++;

        return User::query()->forceCreate([
            'name' => ucfirst($role) . ' Uji',
            'email' => "{$role}-e2e-{$identity}@example.test",
            'phone' => '08123456' . str_pad((string) $identity, 4, '0', STR_PAD_LEFT),
            'password' => bcrypt('secret123'),
            'role' => $role,
            'hamlet_id' => $hamlet?->id,
            'status' => 'active',
        ]);
    }

    private function makeTarget(string $name, ?string $email): ForwardTarget
    {
        return ForwardTarget::create([
            'name' => $name,
            'serves_type' => 'BOTH',
            'email' => $email,
            'is_active' => true,
        ]);
    }

    private function makeApplication(
        Beneficiary $beneficiary,
        Hamlet $hamlet,
        string $status
    ): Application {
        $identity = $this->identity++;

        return Application::query()->forceCreate([
            'ticket_number' => 'SPJ-' . now()->format('Y') . '-' . str_pad((string) $identity, 4, '0', STR_PAD_LEFT),
            'beneficiary_id' => $beneficiary->id,
            'hamlet_id' => $hamlet->id,
            'reporter_name' => 'Pelapor Dusun Lain',
            'reporter_phone' => '081234567809',
            'reporter_relationship' => 'Diri Sendiri',
            'assistance_type' => 'RTLH',
            'status' => $status,
            'description' => 'Pengajuan uji akses.',
            'submitted_at' => now(),
        ]);
    }

    /**
     * @return array<string, array<int, UploadedFile>>
     */
    private function rtlhDocuments(): array
    {
        return [
            'KTP' => [$this->pdf('ktp.pdf')],
            'KK' => [$this->pdf('kk.pdf')],
            'FOTO_RUMAH' => [$this->pdf('foto-rumah.pdf')],
        ];
    }

    private function pdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, self::PDF_BYTES);
    }

    private function image(string $name): UploadedFile
    {
        return UploadedFile::fake()->image($name, 8, 8);
    }

    private function phone(): string
    {
        return '0812' . str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT);
    }

    private function nextNik(): string
    {
        return '350612140585' . str_pad((string) $this->identity++, 4, '0', STR_PAD_LEFT);
    }

    private function nextKkNumber(): string
    {
        return '350612100803' . str_pad((string) $this->identity++, 4, '0', STR_PAD_LEFT);
    }

    /**
     * @return list<string>
     */
    private function privateApplicationValues(Application $application): array
    {
        $beneficiary = $application->beneficiary()->first();

        return array_values(array_filter([
            $beneficiary?->nik,
            $beneficiary?->kk_number,
            $beneficiary?->address,
            $application->reporter_name,
            $application->reporter_phone,
            $application->description,
            $application->needs_description,
        ], fn (?string $value): bool => is_string($value) && $value !== ''));
    }

    /**
     * @param list<string> $privateValues
     */
    private function assertPublicResponseIsPrivate(
        \Illuminate\Testing\TestResponse $response,
        array $privateValues
    ): void {
        $content = $response->getContent();
        foreach ([
            '"nik"',
            '"kk_number"',
            '"address"',
            '"reporter_name"',
            '"reporter_phone"',
            '"beneficiary"',
            '"documents"',
            '"latitude"',
            '"longitude"',
            '"needs_description"',
            '"assistance_details"',
            '"status_note"',
            '"dinas_status"',
            '"letter_number"',
            '"sent_to_email"',
            '"score"',
            '"urgency"',
            '"budget"',
            '"funding"',
        ] as $forbiddenField) {
            $this->assertStringNotContainsString($forbiddenField, $content);
        }
        foreach ($privateValues as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $content);
        }
    }
}
