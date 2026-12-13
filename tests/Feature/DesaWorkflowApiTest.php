<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\ApplicationForwarding;
use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\Document;
use App\Models\DocumentRequirement;
use App\Models\Hamlet;
use App\Models\SurveyCriterion;
use App\Models\User;
use App\Models\Verification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DesaWorkflowApiTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $kasun;
    private User $citizen;
    private Hamlet $hamlet;
    private Beneficiary $beneficiary;

    protected function setUp(): void
    {
        parent::setUp();

        $this->hamlet = Hamlet::create([
            'name' => 'Dusun Uji',
            'code' => 'UJI',
            'status' => 'active',
        ]);
        $this->admin = $this->makeUser('admin');
        $this->kasun = $this->makeUser('kasun');
        $this->citizen = $this->makeUser('public');
        $this->kasun->hamlet_id = $this->hamlet->id;
        $this->kasun->save();
        $this->beneficiary = Beneficiary::create([
            'name' => 'Penerima Uji',
            'nik' => '3506121405850001',
            'kk_number' => '3506121008030002',
            'phone' => '081234567801',
            'hamlet_id' => $this->hamlet->id,
            'rt' => '01',
            'rw' => '02',
            'address' => 'Alamat Pribadi Uji',
        ]);
    }

    public function test_desa_routes_require_login_and_admin_role(): void
    {
        $routes = [
            ['GET', '/api/desa/dashboard'],
            ['GET', '/api/desa/applications/1'],
            ['POST', '/api/desa/applications/1/verify'],
            ['POST', '/api/desa/applications/1/forward'],
            ['GET', '/api/desa/reports/beneficiaries/export'],
            ['GET', '/api/desa/reports/recap'],
            ['GET', '/api/desa/documents/1'],
            ['GET', '/api/desa/forward-targets'],
            ['POST', '/api/desa/forward-targets'],
            ['GET', '/api/desa/forward-targets/1'],
            ['PUT', '/api/desa/forward-targets/1'],
            ['DELETE', '/api/desa/forward-targets/1'],
            ['GET', '/api/desa/survey-criteria'],
            ['GET', '/api/desa/survey-criteria/1'],
            ['POST', '/api/desa/survey-criteria'],
            ['POST', '/api/desa/survey-criteria/reorder'],
            ['PUT', '/api/desa/survey-criteria/1'],
            ['DELETE', '/api/desa/survey-criteria/1'],
            ['GET', '/api/desa/document-requirements'],
            ['GET', '/api/desa/document-requirements/1'],
            ['POST', '/api/desa/document-requirements'],
            ['POST', '/api/desa/document-requirements/bulk'],
            ['PUT', '/api/desa/document-requirements/1'],
            ['DELETE', '/api/desa/document-requirements/1'],
        ];

        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertUnauthorized();
        }

        Sanctum::actingAs($this->kasun);
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertForbidden();
        }

        Sanctum::actingAs($this->citizen);
        foreach ($routes as [$method, $uri]) {
            $this->json($method, $uri)->assertForbidden();
        }

        Sanctum::actingAs($this->admin);
        $this->getJson('/api/desa/dashboard')->assertOk();
        $this->getJson('/api/desa/reports/recap')->assertOk();
        $this->getJson('/api/desa/forward-targets')->assertOk();
        $this->getJson('/api/desa/survey-criteria')->assertOk();
        $this->getJson('/api/desa/document-requirements')->assertOk();
    }

    public function test_dashboard_filters_queue_and_masks_nik_while_detail_whitelists_full_data(): void
    {
        $application = $this->makeApplication('SURVEYED');
        $application->reporter_name = 'Pelapor Uji';
        $application->reporter_phone = '081234567809';
        $application->status_note = 'Catatan untuk petugas';
        $application->save();
        $other = $this->makeApplication('SUBMITTED', 'DISABILITAS');

        Sanctum::actingAs($this->admin);

        $this->getJson('/api/desa/dashboard?status=SURVEYED&type=RTLH')
            ->assertOk()
            ->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.ticket_number', $application->ticket_number)
            ->assertJsonPath('data.0.nik_masked', '350612****')
            ->assertJsonMissing([
                'nik' => $this->beneficiary->nik,
                'reporter_phone' => '081234567809',
            ]);

        $this->getJson('/api/desa/dashboard?status=SUBMITTED&type=DISABILITAS')
            ->assertOk()
            ->assertJsonPath('data.0.ticket_number', $other->ticket_number);

        $verification = Verification::create([
            'application_id' => $application->id,
            'verifier_id' => $this->kasun->id,
            'answers' => [],
            'recommendation' => 'LAYAK_DITERUSKAN',
            'notes' => 'Catatan survei',
            'surveyed_at' => now(),
        ]);
        Document::create([
            'application_id' => $application->id,
            'document_type' => 'KTP',
            'file_path' => 'private/never-return-this-path.jpg',
            'original_filename' => 'ktp.jpg',
            'file_size' => 123,
            'mime_type' => 'image/jpeg',
        ]);
        Document::create([
            'application_id' => $application->id,
            'document_type' => 'FOTO_SURVEI',
            'file_path' => 'private/survey.jpg',
            'original_filename' => 'survey.jpg',
            'file_size' => 456,
            'mime_type' => 'image/jpeg',
            'description' => 'verification_id:' . $verification->id,
        ]);
        AuditLog::create([
            'application_id' => $application->id,
            'actor_name' => 'Kasun Uji',
            'action' => 'STATUS_CHANGED',
            'entity_type' => Application::class,
            'entity_id' => $application->id,
            'old_values' => ['status' => 'SUBMITTED'],
            'new_values' => ['status' => 'SURVEYED', 'meta' => []],
        ]);

        $this->getJson("/api/desa/applications/{$application->id}")
            ->assertOk()
            ->assertJsonPath('data.reporter.phone', '081234567809')
            ->assertJsonPath('data.beneficiary.nik', $this->beneficiary->nik)
            ->assertJsonPath('data.beneficiary.kk_number', $this->beneficiary->kk_number)
            ->assertJsonPath('data.documents.0.document_type', 'KTP')
            ->assertJsonPath('data.surveys.0.photos.0.document_type', 'FOTO_SURVEI')
            ->assertJsonMissing(['file_path' => 'private/never-return-this-path.jpg'])
            ->assertJsonMissing(['priority_score' => 100])
            ->assertJsonMissing(['urgency_level' => 'HIGH']);
    }

    public function test_verify_decisions_apply_allowed_transitions_and_append_status_note(): void
    {
        Sanctum::actingAs($this->admin);

        $approved = $this->makeApplication('SURVEYED');
        $approved->status_note = 'Catatan lama';
        $approved->save();
        $this->makeVerification($approved, 'TIDAK_LAYAK');

        $this->postJson("/api/desa/applications/{$approved->id}/verify", [
            'decision' => 'approve',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['note']);

        $this->postJson("/api/desa/applications/{$approved->id}/verify", [
            'decision' => 'approve',
            'note' => 'Alasan Desa meneruskan.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'VERIFIED');

        $this->assertStringContainsString('Catatan lama', $approved->fresh()->status_note);
        $this->assertStringContainsString('Alasan Desa meneruskan.', $approved->fresh()->status_note);

        $returned = $this->makeApplication('SURVEYED');
        $this->makeVerification($returned);
        $this->postJson("/api/desa/applications/{$returned->id}/verify", [
            'decision' => 'return',
            'note' => 'Mohon lengkapi data.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'NEEDS_COMPLETION');

        $rejected = $this->makeApplication('NEEDS_COMPLETION');
        $this->postJson("/api/desa/applications/{$rejected->id}/verify", [
            'decision' => 'reject',
            'note' => 'Tidak memenuhi persyaratan.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'REJECTED');

        $invalid = $this->makeApplication('SUBMITTED');
        $this->postJson("/api/desa/applications/{$invalid->id}/verify", [
            'decision' => 'approve',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['status']);

        $this->assertDatabaseHas('audit_logs', [
            'application_id' => $returned->id,
            'action' => 'STATUS_CHANGED',
            'user_id' => $this->admin->id,
        ]);
    }

    public function test_dashboard_recap_is_aggregate_only_and_csv_contains_no_personal_data(): void
    {
        $this->makeApplication('VERIFIED');
        Sanctum::actingAs($this->admin);

        $this->getJson('/api/desa/reports/recap')
            ->assertOk()
            ->assertJsonPath('data.0.hamlet', 'Dusun Uji')
            ->assertJsonMissing(['name' => $this->beneficiary->name])
            ->assertJsonMissing(['nik' => $this->beneficiary->nik]);

        $csv = $this->get('/api/desa/reports/recap?format=csv')
            ->assertOk()
            ->streamedContent();

        $this->assertStringContainsString('hamlet_id,dusun,jenis_bantuan,status,jumlah', $csv);
        $this->assertStringNotContainsString($this->beneficiary->name, $csv);
        $this->assertStringNotContainsString($this->beneficiary->nik, $csv);
        $audit = AuditLog::where('action', 'DESA_RECAP_EXPORTED')->firstOrFail();
        $this->assertSame(1, $audit->new_values['row_count']);
        $this->assertSame(['format' => 'csv'], $audit->new_values['filters']);
    }

    public function test_forward_application_route_is_not_a_stub(): void
    {
        Sanctum::actingAs($this->admin);

        $this->postJson('/api/desa/applications/999999/forward', [
            'forwarded_to_name' => 'Dinas Uji',
            'send_email' => false,
        ])->assertNotFound();
    }

    public function test_forward_target_crud_and_used_target_deactivation(): void
    {
        Sanctum::actingAs($this->admin);

        $created = $this->postJson('/api/desa/forward-targets', [
            'name' => 'Dinas Sosial',
            'serves_type' => 'BOTH',
            'email' => '',
            'phone' => '081234567800',
            'address' => 'Kediri',
        ])->assertCreated()
            ->assertJsonPath('data.name', 'Dinas Sosial')
            ->assertJsonPath('data.email', null);

        $targetId = $created->json('data.id');
        $this->putJson("/api/desa/forward-targets/{$targetId}", [
            'name' => 'Dinas Sosial Kabupaten',
        ])->assertOk()
            ->assertJsonPath('data.name', 'Dinas Sosial Kabupaten');

        $this->deleteJson("/api/desa/forward-targets/{$targetId}")
            ->assertOk();
        $this->assertDatabaseMissing('forward_targets', ['id' => $targetId]);

        $usedTarget = \App\Models\ForwardTarget::create([
            'name' => 'Dinas Kesehatan',
            'serves_type' => 'DISABILITAS',
            'email' => null,
            'is_active' => true,
        ]);
        $application = $this->makeApplication('VERIFIED', 'DISABILITAS');
        ApplicationForwarding::create([
            'application_id' => $application->id,
            'forward_target_id' => $usedTarget->id,
            'forwarded_to_name' => $usedTarget->name,
            'letter_number' => '001/DS/2026',
            'sent_via' => 'MANUAL',
            'sent_at' => now(),
            'sent_by' => $this->admin->id,
            'package_pdf_path' => 'private/package.pdf',
        ]);

        $this->deleteJson("/api/desa/forward-targets/{$usedTarget->id}")
            ->assertOk();
        $this->assertDatabaseHas('forward_targets', [
            'id' => $usedTarget->id,
            'is_active' => false,
        ]);
    }

    public function test_survey_criteria_validate_select_and_preserve_used_labels(): void
    {
        Sanctum::actingAs($this->admin);

        $created = $this->postJson('/api/desa/survey-criteria', [
            'type' => 'RTLH',
            'label' => 'Kondisi atap',
            'input_type' => 'select',
            'options' => ['Baik', 'Rusak'],
            'sort_order' => 2,
        ])->assertCreated();
        $criterionId = $created->json('data.id');
        $this->postJson('/api/desa/survey-criteria/reorder', [
            'ids' => [$criterionId],
        ])->assertOk();

        $this->postJson('/api/desa/survey-criteria', [
            'type' => 'RTLH',
            'label' => 'Pilihan tidak valid',
            'input_type' => 'select',
            'options' => ['Sama', 'Sama'],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['options.1']);

        $this->makeVerification($this->makeApplication('SUBMITTED'), 'LAYAK_DITERUSKAN', [
            (string) $criterionId => 'Rusak',
        ]);

        $this->putJson("/api/desa/survey-criteria/{$criterionId}", [
            'label' => 'Label diganti',
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['label']);

        $this->deleteJson("/api/desa/survey-criteria/{$criterionId}")
            ->assertOk();
        $this->assertDatabaseHas('survey_criteria', [
            'id' => $criterionId,
            'label' => 'Kondisi atap',
            'is_active' => false,
        ]);

        $this->postJson('/api/desa/survey-criteria/reorder', [
            'ids' => [],
        ])->assertUnprocessable();
    }

    public function test_document_requirement_bulk_validates_final_alternative_groups_atomically(): void
    {
        Sanctum::actingAs($this->admin);

        $first = $this->makeRequirement('ALTERNATIF_UJI', 'SURAT_A');
        $second = $this->makeRequirement('ALTERNATIF_UJI', 'SURAT_B');

        $this->postJson('/api/desa/document-requirements', [
            'type' => 'RTLH',
            'document_type' => 'SURAT_C',
            'label' => 'Surat alternatif tunggal',
            'is_required' => false,
            'alternative_group' => 'ALTERNATIF_BARU',
            'max_files' => 1,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['alternative_group']);

        $this->postJson('/api/desa/document-requirements/bulk', [
            'requirements' => [
                $this->requirementPayload($first, false),
            ],
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['alternative_group']);

        $this->assertDatabaseHas('document_requirements', [
            'id' => $first->id,
            'is_active' => true,
        ]);

        $this->postJson('/api/desa/document-requirements/bulk', [
            'requirements' => [
                $this->requirementPayload($first, false),
                $this->requirementPayload($second, false),
            ],
        ])->assertOk();

        $this->assertDatabaseHas('document_requirements', [
            'id' => $first->id,
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('document_requirements', [
            'id' => $second->id,
            'is_active' => false,
        ]);
    }

    public function test_document_requirement_delete_deactivates_used_items_and_enforces_unique_type(): void
    {
        Sanctum::actingAs($this->admin);

        $requirement = $this->makeRequirement(null, 'KTP_UJI');
        $this->postJson('/api/desa/document-requirements', [
            'type' => 'RTLH',
            'document_type' => 'KTP_UJI',
            'label' => 'KTP Duplikat',
            'is_required' => true,
            'max_files' => 1,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['document_type']);

        $application = $this->makeApplication('SUBMITTED', 'RTLH');
        Document::create([
            'application_id' => $application->id,
            'document_type' => 'KTP_UJI',
            'file_path' => 'private/ktp.jpg',
            'original_filename' => 'ktp.jpg',
            'file_size' => 10,
            'mime_type' => 'image/jpeg',
        ]);

        $this->deleteJson("/api/desa/document-requirements/{$requirement->id}")
            ->assertOk();
        $this->assertDatabaseHas('document_requirements', [
            'id' => $requirement->id,
            'is_active' => false,
        ]);
    }

    private function makeUser(string $role): User
    {
        static $counter = 0;
        $counter++;

        return User::query()->forceCreate([
            'name' => ucfirst($role) . ' Uji',
            'email' => "{$role}{$counter}@example.test",
            'phone' => '081234567' . str_pad((string) $counter, 3, '0', STR_PAD_LEFT),
            'password' => bcrypt('password'),
            'role' => $role,
            'status' => 'active',
        ]);
    }

    private function makeApplication(string $status, string $type = 'RTLH'): Application
    {
        static $counter = 0;
        $counter++;

        return Application::query()->forceCreate([
            'ticket_number' => 'SPJ-2026-' . str_pad((string) $counter, 4, '0', STR_PAD_LEFT),
            'beneficiary_id' => $this->beneficiary->id,
            'hamlet_id' => $this->hamlet->id,
            'assistance_type' => $type,
            'status' => $status,
            'reporter_name' => 'Pelapor Pribadi',
            'reporter_phone' => '081234567809',
            'description' => 'Deskripsi pengajuan.',
            'submitted_at' => now(),
        ]);
    }

    private function makeVerification(
        Application $application,
        string $recommendation = 'LAYAK_DITERUSKAN',
        array $answers = []
    ): Verification {
        return Verification::create([
            'application_id' => $application->id,
            'verifier_id' => $this->kasun->id,
            'answers' => $answers,
            'recommendation' => $recommendation,
            'notes' => 'Catatan survei.',
            'surveyed_at' => now(),
        ]);
    }

    private function makeRequirement(?string $group, string $documentType): DocumentRequirement
    {
        return DocumentRequirement::create([
            'type' => 'RTLH',
            'doc_type' => $documentType,
            'label' => $documentType,
            'is_required' => false,
            'alternative_group' => $group,
            'max_files' => 1,
            'is_active' => true,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function requirementPayload(DocumentRequirement $requirement, bool $isActive): array
    {
        return [
            'id' => $requirement->id,
            'type' => $requirement->type->value,
            'document_type' => $requirement->doc_type,
            'label' => $requirement->label,
            'is_required' => $requirement->is_required,
            'alternative_group' => $requirement->alternative_group,
            'max_files' => $requirement->max_files,
            'is_active' => $isActive,
        ];
    }
}
