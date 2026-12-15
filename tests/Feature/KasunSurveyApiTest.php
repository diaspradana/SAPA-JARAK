<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\Document;
use App\Models\DocumentRequirement;
use App\Models\Hamlet;
use App\Models\SurveyCriterion;
use App\Models\User;
use App\Services\VerificationService;
use Database\Seeders\DocumentRequirementSeeder;
use Database\Seeders\SurveyCriterionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class KasunSurveyApiTest extends TestCase
{
    use RefreshDatabase;

    private Hamlet $assignedHamlet;
    private Hamlet $otherHamlet;
    private User $kasun;
    private int $sequence = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('private_documents');
        Http::fake();
        config(['services.whatsapp.simulation' => true]);

        $this->assignedHamlet = $this->makeHamlet('Dusun Utara', 'UTR');
        $this->otherHamlet = $this->makeHamlet('Dusun Selatan', 'STL');
        $this->kasun = $this->makeUser('kasun', $this->assignedHamlet);

        $this->seed([
            DocumentRequirementSeeder::class,
            SurveyCriterionSeeder::class,
        ]);
    }

    public function test_kasun_routes_require_authentication_role_and_assigned_hamlet(): void
    {
        $application = $this->makeApplication($this->assignedHamlet);
        $foreignApplication = $this->makeApplication($this->otherHamlet);

        $this->getJson('/api/kasun/queue')->assertUnauthorized();
        $this->getJson('/api/kasun/survey-history')->assertUnauthorized();
        $this->getJson("/api/kasun/applications/{$application->id}")->assertUnauthorized();

        $desa = $this->makeUser('admin', $this->assignedHamlet);
        Sanctum::actingAs($desa);
        $this->getJson('/api/kasun/queue')->assertForbidden();

        Sanctum::actingAs($this->kasun);
        $this->getJson("/api/kasun/applications/{$foreignApplication->id}")->assertForbidden();
        $this->postJson("/api/kasun/applications/{$foreignApplication->id}/survey", [
            'recommendation' => 'TIDAK_LAYAK',
            'answers' => ['999999' => true],
        ])->assertForbidden();
        $this->postJson("/api/kasun/applications/{$foreignApplication->id}/complete-data", [
            'documents' => ['JENIS_RAHASIA' => []],
        ])->assertForbidden();
    }

    public function test_survey_history_is_scoped_to_the_kasun_and_assigned_hamlet(): void
    {
        $assignedApplication = $this->makeApplication($this->assignedHamlet);
        Sanctum::actingAs($this->kasun);
        $this->submitSurvey($assignedApplication, [
            'recommendation' => 'PERLU_DILENGKAPI',
            'status_note' => 'Mohon lengkapi data alamat.',
            'notes' => 'Perlu melengkapi data alamat.',
        ])->assertOk();
        $verification = $assignedApplication->verifications()->firstOrFail();
        $this->assertSame($this->kasun->id, $verification->verifier_id);
        $this->assertNotNull($verification->surveyed_at);

        $otherKasun = $this->makeUser('kasun', $this->otherHamlet);
        $foreignApplication = $this->makeApplication($this->otherHamlet);
        Sanctum::actingAs($otherKasun);
        $this->submitSurvey($foreignApplication)->assertOk();

        Sanctum::actingAs($this->kasun);
        $response = $this->getJson('/api/kasun/survey-history?per_page=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('data.0.application_id', $assignedApplication->id)
            ->assertJsonPath('data.0.ticket_number', $assignedApplication->ticket_number)
            ->assertJsonPath('data.0.recommendation_label', 'Perlu dilengkapi')
            ->assertJsonPath('data.0.notes', 'Perlu melengkapi data alamat.');

        $this->assertSame(
            [$assignedApplication->id],
            array_column($response->json('data'), 'application_id')
        );
        $this->getJson('/api/kasun/survey-history?per_page=0')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['per_page']);
    }

    public function test_queue_is_scoped_filtered_paginated_and_masks_nik(): void
    {
        $firstBeneficiary = $this->makeBeneficiary($this->assignedHamlet, [
            'nik' => '1234567890123456',
            'kk_number' => '6543210987654321',
        ]);
        $first = $this->makeApplication(
            $this->assignedHamlet,
            'SUBMITTED',
            [],
            $firstBeneficiary
        );
        $second = $this->makeApplication($this->assignedHamlet, 'NEEDS_COMPLETION');
        $this->makeApplication($this->otherHamlet, 'SUBMITTED');
        $this->makeApplication($this->assignedHamlet, 'SURVEYED');
        Sanctum::actingAs($this->kasun);

        $response = $this->getJson('/api/kasun/queue?per_page=1')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonPath('meta.per_page', 1)
            ->assertJsonPath('data.0.id', $second->id);

        $response->assertJsonMissingPath('data.0.kk_number');
        $response->assertJsonMissingPath('data.0.beneficiary.nik');
        $this->assertSame(
            '123456****',
            $this->getJson('/api/kasun/queue?status=SUBMITTED')->json('data.0.nik_masked')
        );
        $this->assertNotSame($first->id, $second->id);
        $this->getJson('/api/kasun/queue?status=VERIFIED')->assertUnprocessable();
    }

    public function test_survey_criteria_returns_active_fields_in_sort_order(): void
    {
        $inactive = SurveyCriterion::where('type', 'RTLH')->firstOrFail();
        $inactive->update(['is_active' => false]);
        Sanctum::actingAs($this->kasun);

        $response = $this->getJson('/api/kasun/survey-criteria?type=RTLH')->assertOk();
        $this->assertNotContains($inactive->id, array_column($response->json('data'), 'id'));
        $orders = array_column($response->json('data'), 'sort_order');
        $sortedOrders = $orders;
        sort($sortedOrders);
        $this->assertSame($sortedOrders, $orders);
        $this->assertSame(
            ['id', 'type', 'label', 'input_type', 'options', 'sort_order'],
            array_keys($response->json('data.0'))
        );
        $this->getJson('/api/kasun/survey-criteria?type=INVALID')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['type']);
    }

    public function test_answer_types_are_validated_against_active_criteria(): void
    {
        Sanctum::actingAs($this->kasun);
        $boolean = SurveyCriterion::where('type', 'RTLH')->where('input_type', 'boolean')->firstOrFail();
        $text = SurveyCriterion::where('type', 'RTLH')->where('input_type', 'text')->firstOrFail();
        $select = SurveyCriterion::where('type', 'DISABILITAS')->where('input_type', 'select')->firstOrFail();

        $valid = $this->makeApplication($this->assignedHamlet);
        $this->submitSurvey($valid, [
            'answers' => [
                (string) $boolean->id => true,
                (string) $text->id => 'Teks survei',
            ],
        ])->assertOk();
        $this->assertSame([
            (string) $boolean->id => true,
            (string) $text->id => 'Teks survei',
        ], $valid->latestVerification()->firstOrFail()->answers);

        $invalidBoolean = $this->makeApplication($this->assignedHamlet);
        $this->submitSurvey($invalidBoolean, [
            'answers' => [(string) $boolean->id => 'true'],
        ])->assertUnprocessable()->assertJsonValidationErrors(["answers.{$boolean->id}"]);

        $invalidText = $this->makeApplication($this->assignedHamlet);
        $this->submitSurvey($invalidText, [
            'answers' => [(string) $text->id => str_repeat('x', 1001)],
        ])->assertUnprocessable()->assertJsonValidationErrors(["answers.{$text->id}"]);

        $invalidSelect = $this->makeApplication($this->assignedHamlet, 'SUBMITTED', [
            'assistance_type' => 'DISABILITAS',
        ]);
        $this->submitSurvey($invalidSelect, [
            'answers' => [(string) $select->id => 'Pilihan palsu'],
        ])->assertUnprocessable()->assertJsonValidationErrors(["answers.{$select->id}"]);

        $unknown = $this->makeApplication($this->assignedHamlet);
        $this->submitSurvey($unknown, [
            'answers' => ['999999' => true],
        ])->assertUnprocessable()->assertJsonValidationErrors(['answers.999999']);
    }

    public function test_multipart_boolean_answers_accept_one_and_zero_without_changing_json_contract(): void
    {
        Sanctum::actingAs($this->kasun);
        $booleanCriteria = SurveyCriterion::where('type', 'RTLH')
            ->where('input_type', 'boolean')
            ->orderBy('id')
            ->take(2)
            ->get();
        $this->assertCount(2, $booleanCriteria);

        $application = $this->makeApplication($this->assignedHamlet);
        $answers = [
            (string) $booleanCriteria[0]->id => '1',
            (string) $booleanCriteria[1]->id => '0',
        ];

        $this->submitSurvey($application, [
            'recommendation' => 'LAYAK_DITERUSKAN',
            'answers' => $answers,
        ], [$this->png('multipart-survey.png')])->assertOk();

        $this->assertSame([
            (string) $booleanCriteria[0]->id => true,
            (string) $booleanCriteria[1]->id => false,
        ], $application->latestVerification()->firstOrFail()->answers);

        $jsonApplication = $this->makeApplication($this->assignedHamlet);
        $jsonResponse = $this->postJson("/api/kasun/applications/{$jsonApplication->id}/survey", [
            'recommendation' => 'TIDAK_LAYAK',
            'answers' => [(string) $booleanCriteria[0]->id => true],
        ])->assertOk();

        $this->assertSame(
            true,
            $jsonApplication->latestVerification()->firstOrFail()->answers[(string) $booleanCriteria[0]->id]
        );
        $jsonResponse->assertJsonPath('data.status', 'SURVEYED');
    }

    public function test_recommendations_map_to_the_requested_application_statuses(): void
    {
        Sanctum::actingAs($this->kasun);

        $layak = $this->makeApplication($this->assignedHamlet);
        $this->submitSurvey($layak, [
            'recommendation' => 'LAYAK_DITERUSKAN',
        ], [$this->png('layak.png')])
            ->assertOk()
            ->assertJsonPath('data.status', 'SURVEYED');

        $tidakLayak = $this->makeApplication($this->assignedHamlet);
        $this->submitSurvey($tidakLayak, [
            'recommendation' => 'TIDAK_LAYAK',
        ])->assertOk()->assertJsonPath('data.status', 'SURVEYED');

        $needsCompletion = $this->makeApplication($this->assignedHamlet, 'SUBMITTED', [
            'status_note' => 'Dusun berbeda dari data penerima terdaftar',
        ]);
        $this->submitSurvey($needsCompletion, [
            'recommendation' => 'PERLU_DILENGKAPI',
            'status_note' => 'Mohon lengkapi kartu keluarga.',
        ])->assertOk()->assertJsonPath('data.status', 'NEEDS_COMPLETION');

        $this->assertSame(
            "Dusun berbeda dari data penerima terdaftar\nMohon lengkapi kartu keluarga.",
            $needsCompletion->fresh()->status_note
        );
        $audit = AuditLog::where('application_id', $layak->id)
            ->where('action', 'STATUS_CHANGED')
            ->firstOrFail();
        $this->assertSame('LAYAK_DITERUSKAN', $audit->new_values['meta']['recommendation']);
        $this->assertSame(1, $audit->new_values['meta']['photo_count']);
        $this->assertSame($this->kasun->name, $audit->actor_name);
        $this->assertSame($this->kasun->id, $audit->new_values['meta']['actor_user_id']);
    }

    public function test_complete_data_uploads_additional_documents_with_kasun_as_uploader(): void
    {
        $application = $this->makeApplication($this->assignedHamlet, 'NEEDS_COMPLETION');
        Sanctum::actingAs($this->kasun);

        $this->withHeader('Accept', 'application/json')
            ->post("/api/kasun/applications/{$application->id}/complete-data", [
                'documents' => [
                    'KTP' => [$this->pdf('ktp.pdf')],
                ],
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'SUBMITTED');

        $document = Document::where('application_id', $application->id)->firstOrFail();
        $this->assertSame('KTP', $document->document_type);
        $this->assertSame($this->kasun->id, $document->uploaded_by);
        Storage::disk('private_documents')->assertExists($document->file_path);
    }

    public function test_survey_requires_submitted_status_and_a_photo_for_layak_recommendation(): void
    {
        Sanctum::actingAs($this->kasun);
        $surveyed = $this->makeApplication($this->assignedHamlet, 'SURVEYED');
        $this->submitSurvey($surveyed, [
            'recommendation' => 'TIDAK_LAYAK',
        ])->assertUnprocessable()->assertJsonValidationErrors(['status']);
        $this->assertDatabaseCount('verifications', 0);

        $submitted = $this->makeApplication($this->assignedHamlet);
        $this->submitSurvey($submitted, [
            'recommendation' => 'LAYAK_DITERUSKAN',
        ])->assertUnprocessable()->assertJsonValidationErrors(['photos']);

        $this->submitSurvey($submitted, [
            'recommendation' => 'PERLU_DILENGKAPI',
        ])->assertUnprocessable()->assertJsonValidationErrors(['status_note']);

        $this->submitSurvey($submitted, [
            'recommendation' => 'TIDAK_LAYAK',
            'latitude' => -12,
        ])->assertUnprocessable()->assertJsonValidationErrors(['latitude']);

        $tooManyPhotos = array_map(
            fn (int $index) => $this->png("foto-{$index}.png"),
            range(1, 6)
        );
        $this->submitSurvey($submitted, [
            'recommendation' => 'LAYAK_DITERUSKAN',
        ], $tooManyPhotos)->assertUnprocessable()->assertJsonValidationErrors(['photos']);
    }

    public function test_survey_photos_are_private_and_detail_never_exposes_file_paths(): void
    {
        Sanctum::actingAs($this->kasun);
        $application = $this->makeApplication($this->assignedHamlet);

        $this->submitSurvey($application, [
            'recommendation' => 'LAYAK_DITERUSKAN',
        ], [$this->png('foto-lapangan.png')])->assertOk();

        $document = Document::where('application_id', $application->id)->firstOrFail();
        $this->assertSame('FOTO_SURVEI', $document->document_type);
        $this->assertSame($this->kasun->id, $document->uploaded_by);
        Storage::disk('private_documents')->assertExists($document->file_path);

        $response = $this->getJson("/api/kasun/applications/{$application->id}")->assertOk();
        $response->assertJsonPath('data.documents.0.id', $document->id);
        $response->assertJsonPath('data.documents.0.document_type', 'FOTO_SURVEI');
        $response->assertJsonMissingPath('data.documents.0.file_path');
        $this->assertStringNotContainsString($document->file_path, $response->getContent());
    }

    public function test_survey_transaction_rolls_back_rows_and_cleans_files_on_failure(): void
    {
        $application = $this->makeApplication($this->assignedHamlet);
        $data = [
            'recommendation' => 'LAYAK_DITERUSKAN',
            'answers' => [],
            'notes' => null,
            'latitude' => null,
            'longitude' => null,
        ];

        try {
            app(VerificationService::class)->submitKasunSurvey(
                $application,
                $this->kasun,
                $data,
                [$this->png('valid.png'), $this->pdf('not-a-photo.pdf')]
            );
            $this->fail('A PDF cannot be stored as a survey photo.');
        } catch (\Illuminate\Validation\ValidationException) {
            $this->assertDatabaseCount('verifications', 0);
            $this->assertDatabaseCount('documents', 0);
            $this->assertSame('SUBMITTED', $application->fresh()->status->value);
            $this->assertSame([], Storage::disk('private_documents')->allFiles());
        }
    }

    public function test_complete_data_fills_only_empty_fields_and_returns_application_to_queue(): void
    {
        $beneficiary = $this->makeBeneficiary($this->assignedHamlet, [
            'nik' => '1234567890123456',
            'kk_number' => null,
            'phone' => null,
        ]);
        $application = $this->makeApplication($this->assignedHamlet, 'NEEDS_COMPLETION', [], $beneficiary);
        Sanctum::actingAs($this->kasun);

        $this->withHeader('Accept', 'application/json')
            ->post("/api/kasun/applications/{$application->id}/complete-data", [
                'nik' => '6543210987654321',
                'kk_number' => '1111222233334444',
                'phone' => '081234567899',
            ])
            ->assertOk()
            ->assertJsonPath('data.status', 'SUBMITTED');

        $beneficiary->refresh();
        $this->assertSame('1234567890123456', $beneficiary->nik);
        $this->assertSame('1111222233334444', $beneficiary->kk_number);
        $this->assertSame('081234567899', $beneficiary->phone);
        $audit = AuditLog::where('application_id', $application->id)
            ->where('action', 'STATUS_CHANGED')
            ->latest('id')
            ->firstOrFail();
        $this->assertSame('SUBMITTED', $audit->new_values['status']);
        $this->assertSame(['kk_number', 'phone'], $audit->new_values['meta']['completed_fields']);
        $this->assertSame($this->kasun->name, $audit->actor_name);
    }

    public function test_complete_data_rejects_nik_used_by_other_beneficiary_with_active_same_type(): void
    {
        $existing = $this->makeBeneficiary($this->assignedHamlet, [
            'nik' => '2222333344445555',
        ]);
        $this->makeApplication($this->assignedHamlet, 'SUBMITTED', [], $existing);
        $target = $this->makeApplication($this->assignedHamlet, 'NEEDS_COMPLETION');
        Sanctum::actingAs($this->kasun);

        $this->postJson("/api/kasun/applications/{$target->id}/complete-data", [
            'nik' => '2222333344445555',
        ])
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.nik.0',
                'Data identitas tidak dapat digunakan untuk melengkapi pengajuan ini.'
            );

        $this->assertSame('NEEDS_COMPLETION', $target->fresh()->status->value);
        $this->assertNull($target->beneficiary->fresh()->nik);
    }

    public function test_complete_data_is_only_available_for_needs_completion_status(): void
    {
        $application = $this->makeApplication($this->assignedHamlet, 'SUBMITTED');
        Sanctum::actingAs($this->kasun);

        $this->postJson("/api/kasun/applications/{$application->id}/complete-data", [
            'phone' => '081234567899',
        ])->assertUnprocessable()->assertJsonValidationErrors(['status']);
    }

    public function test_resurvey_after_completion_creates_a_new_verification_row(): void
    {
        $application = $this->makeApplication($this->assignedHamlet, 'SUBMITTED');
        Sanctum::actingAs($this->kasun);

        $this->submitSurvey($application, [
            'recommendation' => 'PERLU_DILENGKAPI',
            'status_note' => 'Lengkapi nomor kartu keluarga.',
        ])->assertOk()->assertJsonPath('data.status', 'NEEDS_COMPLETION');

        $this->postJson("/api/kasun/applications/{$application->id}/complete-data", [
            'kk_number' => '9999888877776666',
        ])->assertOk()->assertJsonPath('data.status', 'SUBMITTED');

        $this->submitSurvey($application, [
            'recommendation' => 'LAYAK_DITERUSKAN',
        ], [$this->png('survei-ulang.png')])
            ->assertOk()
            ->assertJsonPath('data.status', 'SURVEYED');

        $this->assertDatabaseCount('verifications', 2);
        $this->assertCount(2, $application->verifications()->get());
    }

    public function test_large_gps_distance_is_recorded_as_internal_warning_without_rejection(): void
    {
        $application = $this->makeApplication($this->assignedHamlet, 'SUBMITTED', [
            'latitude' => -7.0000000,
            'longitude' => 110.0000000,
        ]);
        Sanctum::actingAs($this->kasun);

        $this->submitSurvey($application, [
            'recommendation' => 'TIDAK_LAYAK',
            'latitude' => -7.0100000,
            'longitude' => 110.0100000,
        ])->assertOk()->assertJsonPath('data.status', 'SURVEYED');

        $verification = $application->latestVerification()->firstOrFail();
        $this->assertStringContainsString('Peringatan: lokasi survei berjarak sekitar', $verification->notes);
    }

    private function submitSurvey(
        Application $application,
        array $overrides = [],
        array $photos = []
    ) {
        $data = array_replace([
            'recommendation' => 'TIDAK_LAYAK',
            'answers' => [],
            'notes' => 'Catatan survei',
        ], $overrides);
        if ($photos !== []) {
            $data['photos'] = $photos;
        }

        return $this->withHeader('Accept', 'application/json')
            ->post("/api/kasun/applications/{$application->id}/survey", $data);
    }

    private function makeHamlet(string $name, string $code): Hamlet
    {
        return Hamlet::create([
            'name' => $name,
            'code' => $code,
            'status' => 'active',
        ]);
    }

    private function makeUser(string $role, Hamlet $hamlet): User
    {
        return User::query()->forceCreate([
            'name' => 'Pengguna ' . $role,
            'email' => $role . '-' . uniqid() . '@example.test',
            'phone' => '0812' . str_pad((string) ++$this->sequence, 8, '0', STR_PAD_LEFT),
            'password' => 'password',
            'role' => $role,
            'hamlet_id' => $hamlet->id,
            'status' => 'active',
        ]);
    }

    private function makeBeneficiary(Hamlet $hamlet, array $overrides = []): Beneficiary
    {
        return Beneficiary::create(array_replace([
            'name' => 'Penerima Uji',
            'nik' => null,
            'kk_number' => null,
            'phone' => null,
            'hamlet_id' => $hamlet->id,
            'rt' => '01',
            'rw' => '02',
            'address' => 'Alamat Uji',
        ], $overrides));
    }

    private function makeApplication(
        Hamlet $hamlet,
        string $status = 'SUBMITTED',
        array $overrides = [],
        ?Beneficiary $beneficiary = null
    ): Application {
        $beneficiary ??= $this->makeBeneficiary($hamlet);

        return Application::query()->forceCreate(array_replace([
            'ticket_number' => 'KASUN-' . $hamlet->code . '-' . uniqid(),
            'beneficiary_id' => $beneficiary->id,
            'hamlet_id' => $hamlet->id,
            'reporter_name' => 'Pelapor Uji',
            'reporter_phone' => '081234567890',
            'reporter_relationship' => 'Diri Sendiri',
            'assistance_type' => 'RTLH',
            'status' => $status,
            'description' => 'Deskripsi pengajuan',
            'submitted_at' => now(),
        ], $overrides));
    }

    private function png(string $name): UploadedFile
    {
        $chunk = static fn (string $type, string $data): string =>
            pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
        $bytes = "\x89PNG\r\n\x1a\n"
            . $chunk('IHDR', pack('NNCCCCC', 1, 1, 8, 6, 0, 0, 0))
            . $chunk('IDAT', gzcompress("\x00\xff\x00\x00\xff"))
            . $chunk('IEND', '');

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }

    private function pdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            $name,
            "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF"
        );
    }
}
