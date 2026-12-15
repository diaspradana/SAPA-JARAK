<?php

namespace Tests\Feature;

use App\Enums\ApplicationStatus;
use App\Enums\AssistanceType;
use App\Enums\CriterionInputType;
use App\Enums\DinasStatus;
use App\Enums\ForwardTargetType;
use App\Enums\Recommendation;
use App\Enums\SentVia;
use App\Models\Application;
use App\Models\ApplicationForwarding;
use App\Models\Beneficiary;
use App\Models\Document;
use App\Models\DocumentRequirement;
use App\Models\ForwardTarget;
use App\Models\Hamlet;
use App\Models\SurveyCriterion;
use App\Models\User;
use App\Models\Verification;
use App\Models\Setting;
use App\Services\AdminInvitationCodeService;
use Database\Seeders\ApplicationSeeder;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class WorkflowModelsAndSeedersTest extends TestCase
{
    use RefreshDatabase;

    public function test_workflow_models_cast_enums_filter_scopes_and_expose_relations(): void
    {
        [$hamlet, $beneficiary, $kasun, $application] = $this->makeWorkflowRecords();

        $surveyCriterion = SurveyCriterion::create([
            'type' => AssistanceType::RTLH,
            'label' => 'Kondisi atap',
            'input_type' => CriterionInputType::BOOLEAN,
            'options' => null,
            'is_active' => true,
        ]);
        SurveyCriterion::create([
            'type' => AssistanceType::DISABILITAS,
            'label' => 'Jenis disabilitas',
            'input_type' => CriterionInputType::TEXT,
            'is_active' => false,
        ]);

        $requirement = DocumentRequirement::create([
            'type' => AssistanceType::RTLH,
            'doc_type' => 'KTP',
            'label' => 'KTP',
            'is_required' => true,
            'max_files' => 1,
            'is_active' => true,
        ]);
        DocumentRequirement::create([
            'type' => AssistanceType::DISABILITAS,
            'doc_type' => 'FOTO_KONDISI',
            'label' => 'Foto kondisi',
            'is_required' => true,
            'alternative_group' => 'proof',
            'is_active' => false,
        ]);

        $rtlhTarget = ForwardTarget::create([
            'name' => 'Dinas RTLH uji',
            'serves_type' => ForwardTargetType::RTLH,
            'is_active' => true,
        ]);
        $bothTarget = ForwardTarget::create([
            'name' => 'Dinas umum uji',
            'serves_type' => ForwardTargetType::BOTH,
            'is_active' => true,
        ]);
        ForwardTarget::create([
            'name' => 'Dinas Disabilitas nonaktif uji',
            'serves_type' => ForwardTargetType::DISABILITAS,
            'is_active' => false,
        ]);

        $verification = Verification::create([
            'application_id' => $application->id,
            'verifier_id' => $kasun->id,
            'verification_level' => 'KASUN',
            'answers' => [(string) $surveyCriterion->id => true],
            'recommendation' => Recommendation::LAYAK_DITERUSKAN,
            'surveyed_at' => now(),
        ]);
        $document = Document::create([
            'application_id' => $application->id,
            'document_type' => 'KTP',
            'file_path' => 'private/uji-ktp.pdf',
            'original_filename' => 'ktp.pdf',
            'uploaded_by' => $kasun->id,
        ]);
        $forwarding = ApplicationForwarding::create([
            'application_id' => $application->id,
            'forward_target_id' => $rtlhTarget->id,
            'forwarded_to_name' => $rtlhTarget->name,
            'letter_number' => '001/DP/2026',
            'sent_via' => SentVia::EMAIL,
            'sent_at' => now(),
            'sent_by' => $kasun->id,
            'package_pdf_path' => 'private/paket-uji.pdf',
            'dinas_status' => DinasStatus::RECEIVED,
        ]);

        $this->assertSame(ApplicationStatus::SUBMITTED, $application->status);
        $this->assertSame(AssistanceType::RTLH, $application->assistance_type);
        $this->assertTrue($application->is_on_behalf);
        $this->assertSame(Recommendation::LAYAK_DITERUSKAN, $verification->recommendation);
        $this->assertSame(['' . $surveyCriterion->id => true], $verification->answers);
        $this->assertSame(SentVia::EMAIL, $forwarding->sent_via);
        $this->assertSame(DinasStatus::RECEIVED, $forwarding->dinas_status);
        $this->assertSame(AssistanceType::RTLH, $surveyCriterion->type);
        $this->assertSame(CriterionInputType::BOOLEAN, $surveyCriterion->input_type);
        $this->assertTrue($surveyCriterion->is_active);
        $this->assertSame(ForwardTargetType::RTLH, $rtlhTarget->serves_type);

        $this->assertSame([$surveyCriterion->id], SurveyCriterion::active()->forType(AssistanceType::RTLH)->pluck('id')->all());
        $this->assertSame([$requirement->id], DocumentRequirement::active()->forType('RTLH')->pluck('id')->all());
        $this->assertEqualsCanonicalizing(
            [$rtlhTarget->id, $bothTarget->id],
            ForwardTarget::active()->forType(AssistanceType::RTLH)->pluck('id')->all(),
        );
        $this->assertCount(1, $application->forwardings);
        $this->assertSame($application->id, $forwarding->application->id);
        $this->assertSame($rtlhTarget->id, $forwarding->forwardTarget->id);
        $this->assertSame($kasun->id, $forwarding->sender->id);
        $this->assertSame($application->id, $document->application->id);
        $this->assertTrue($kasun->isKasun());
        $this->assertFalse($kasun->isDesa());
        $this->assertSame([$application->id], $beneficiary->applications->pluck('id')->all());

        $desa = User::query()->forceCreate([
            'name' => 'Admin Desa Uji',
            'email' => 'admin-uji@example.test',
            'phone' => '080000000002',
            'password' => 'password',
            'role' => 'admin',
        ]);
        $this->assertTrue($desa->isDesa());
        $this->assertFalse($desa->isKasun());
    }

    public function test_unknown_legacy_status_returns_null_and_logs_a_warning(): void
    {
        [, , , $application] = $this->makeWorkflowRecords();
        DB::table('applications')->where('id', $application->id)->update(['status' => 'DRAFT']);

        Log::shouldReceive('warning')
            ->once()
            ->withArgs(fn (string $message, array $context): bool => $context['attribute'] === 'status'
                && $context['value'] === 'DRAFT');

        $this->assertNull($application->fresh()->status);
    }

    public function test_database_seeders_are_idempotent_and_use_revised_demo_data(): void
    {
        $this->seed();
        $this->seed();

        $this->assertSame(7, DocumentRequirement::count());
        $this->assertSame(8, SurveyCriterion::count());
        $this->assertSame(2, ForwardTarget::count());
        $this->assertSame(3, Application::count());
        $this->assertDatabaseHas('applications', [
            'ticket_number' => 'SPJ-2026-0001',
            'status' => ApplicationStatus::VERIFIED->value,
        ]);
        $this->assertDatabaseHas('applications', [
            'ticket_number' => 'SPJ-2026-0002',
            'status' => ApplicationStatus::NEEDS_COMPLETION->value,
        ]);
        $this->assertDatabaseHas('document_requirements', [
            'type' => AssistanceType::DISABILITAS->value,
            'doc_type' => 'SURAT_DISABILITAS',
            'alternative_group' => 'proof',
        ]);
        $this->assertDatabaseHas('document_requirements', [
            'type' => AssistanceType::DISABILITAS->value,
            'doc_type' => 'FOTO_KONDISI',
            'alternative_group' => 'proof',
        ]);
        $this->assertSame(4, DB::table('settings')->where('group', 'letter')->count());
        $this->assertDatabaseMissing('settings', ['key' => 'village.active_budget_year']);
        $this->assertSame(0, DB::table('fundings')->count());
        $this->assertSame(0, DB::table('procurements')->count());
        $this->assertSame(0, DB::table('handovers')->count());
    }

    public function test_production_database_seeder_runs_master_data_but_no_demo_accounts_or_applications(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        try {
            $this->app->make(DatabaseSeeder::class)->run();
            $this->app->make(UserSeeder::class)->run();
            $this->app->make(ApplicationSeeder::class)->run();

            $this->assertSame('production', app()->environment());
            $this->assertSame(0, User::count());
            $this->assertSame(0, Application::count());
            $this->assertGreaterThan(0, Hamlet::count());
            $this->assertGreaterThan(0, DocumentRequirement::count());
            $this->assertGreaterThan(0, SurveyCriterion::count());
            $this->assertGreaterThan(0, ForwardTarget::count());
            $this->assertGreaterThan(0, Setting::count());
        } finally {
            $this->app->detectEnvironment(fn () => 'testing');
        }
    }

    public function test_invitation_codes_for_kasun_are_bound_to_an_active_hamlet(): void
    {
        User::query()->forceCreate([
            'name' => 'Admin Uji',
            'phone' => '080000000003',
            'password' => 'password',
            'role' => 'admin',
        ]);
        $firstHamlet = Hamlet::create([
            'name' => 'Dusun Undangan',
            'code' => 'UND',
            'status' => 'active',
        ]);
        $secondHamlet = Hamlet::create([
            'name' => 'Dusun Lain',
            'code' => 'LAIN',
            'status' => 'active',
        ]);
        $service = app(AdminInvitationCodeService::class);
        $invitation = $service->issue('kasun', 24, $firstHamlet->id);

        $this->assertFalse($service->consume($invitation['code'], 'kasun', $secondHamlet->id));
        $this->assertTrue($service->consume($invitation['code'], 'kasun', $firstHamlet->id));
    }

    private function makeWorkflowRecords(): array
    {
        $hamlet = Hamlet::create([
            'name' => 'Dusun Uji',
            'code' => 'UJI',
            'status' => 'active',
        ]);
        $beneficiary = Beneficiary::create([
            'name' => 'Warga Uji',
            'hamlet_id' => $hamlet->id,
            'address' => 'Alamat uji',
        ]);
        $kasun = User::query()->forceCreate([
            'name' => 'Kasun Uji',
            'email' => 'kasun-uji@example.test',
            'phone' => '080000000001',
            'password' => 'password',
            'role' => 'kasun',
            'hamlet_id' => $hamlet->id,
        ]);
        $application = Application::query()->forceCreate([
            'ticket_number' => 'SPJ-2026-9901',
            'beneficiary_id' => $beneficiary->id,
            'hamlet_id' => $hamlet->id,
            'reporter_relationship' => 'Diri Sendiri',
            'assistance_type' => AssistanceType::RTLH,
            'status' => ApplicationStatus::SUBMITTED,
            'is_on_behalf' => true,
            'submitted_at' => now(),
        ]);

        return [$hamlet, $beneficiary, $kasun, $application];
    }
}
