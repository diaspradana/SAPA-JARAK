<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LegacyApplicationStatusMigrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_revised_schema_is_created_from_all_migrations(): void
    {
        foreach ([
            'survey_criteria',
            'document_requirements',
            'forward_targets',
            'application_forwardings',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table: {$table}");
        }

        foreach (['is_on_behalf', 'status_note', 'latitude', 'longitude'] as $column) {
            $this->assertTrue(Schema::hasColumn('applications', $column), "Missing applications.{$column}");
        }

        foreach (['answers', 'surveyed_at'] as $column) {
            $this->assertTrue(Schema::hasColumn('verifications', $column), "Missing verifications.{$column}");
        }

        $this->assertSame('varchar', Schema::getColumnType('applications', 'status'));
        $this->assertSame('varchar', Schema::getColumnType('documents', 'document_type'));
        $this->assertSame('varchar', Schema::getColumnType('verifications', 'recommendation'));
    }

    public function test_legacy_status_and_recommendation_mapping_is_idempotent_and_reversible(): void
    {
        $hamletId = DB::table('hamlets')->insertGetId([
            'name' => 'Dusun Uji',
            'code' => 'UJI',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $beneficiaryId = DB::table('beneficiaries')->insertGetId([
            'name' => 'Warga Uji',
            'hamlet_id' => $hamletId,
            'address' => 'Alamat uji',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $expectedStatuses = [
            'SUBMITTED' => 'SUBMITTED',
            'WAITING_KASUN_VERIFICATION' => 'SUBMITTED',
            'KASUN_VERIFICATION' => 'SUBMITTED',
            'RETURNED_WITH_NOTES' => 'NEEDS_COMPLETION',
            'FORWARDED_TO_VILLAGE' => 'SURVEYED',
            'VILLAGE_REVIEW' => 'SURVEYED',
            'REJECTED' => 'REJECTED',
            'APPROVED' => 'VERIFIED',
            'FUNDING_ALLOCATED' => 'VERIFIED',
            'PROCUREMENT_IN_PROGRESS' => 'VERIFIED',
            'READY_FOR_HANDOVER' => 'VERIFIED',
            'COMPLETED' => 'VERIFIED',
        ];

        $applicationIds = [];
        foreach ($expectedStatuses as $legacyStatus => $_expectedStatus) {
            $applicationIds[$legacyStatus] = $this->createTestApplication(
                $legacyStatus,
                $beneficiaryId,
                $hamletId,
                now()
            );
        }

        $draftId = $this->createTestApplication('DRAFT', $beneficiaryId, $hamletId, null);
        $unmappedDraftId = $this->createTestApplication('DRAFT', $beneficiaryId, $hamletId, now());

        $recommendationIds = [];
        foreach (['LAYAK', 'DIKEMBALIKAN', 'TIDAK_LAYAK'] as $recommendation) {
            $applicationId = $this->createTestApplication(
                'SUBMITTED',
                $beneficiaryId,
                $hamletId,
                now()
            );
            $recommendationIds[$recommendation] = DB::table('verifications')->insertGetId([
                'application_id' => $applicationId,
                'verification_level' => 'KASUN',
                'recommendation' => $recommendation,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $migration = require database_path('migrations/2026_12_13_000008_map_legacy_application_statuses.php');
        $migration->up();

        foreach ($expectedStatuses as $legacyStatus => $expectedStatus) {
            $application = DB::table('applications')->find($applicationIds[$legacyStatus]);
            $this->assertSame($expectedStatus, $application->status, "Incorrect mapping for {$legacyStatus}");
            if ($expectedStatus === 'VERIFIED') {
                $this->assertSame('Data dari alur lama', $application->status_note);
            }
        }

        $this->assertNotNull(DB::table('applications')->find($draftId)->deleted_at);
        $this->assertSame('Soft-deleted by legacy status migration', DB::table('applications')->find($draftId)->status_note);
        $this->assertNull(DB::table('applications')->find($unmappedDraftId)->deleted_at);
        $this->assertSame('DRAFT', DB::table('applications')->find($unmappedDraftId)->status);
        $this->assertSame(1, DB::table('applications')
            ->where('status', 'DRAFT')
            ->whereNull('submitted_at')
            ->whereNotNull('deleted_at')
            ->count());

        $expectedRecommendations = [
            'LAYAK' => 'LAYAK_DITERUSKAN',
            'DIKEMBALIKAN' => 'PERLU_DILENGKAPI',
            'TIDAK_LAYAK' => 'TIDAK_LAYAK',
        ];
        foreach ($expectedRecommendations as $oldValue => $newValue) {
            $this->assertSame(
                $newValue,
                DB::table('verifications')->find($recommendationIds[$oldValue])->recommendation
            );
        }

        $draftDeletedAt = DB::table('applications')->find($draftId)->deleted_at;
        $migration->up();
        $this->assertSame($draftDeletedAt, DB::table('applications')->find($draftId)->deleted_at);
        $this->assertSame('VERIFIED', DB::table('applications')->find($applicationIds['APPROVED'])->status);

        $newVerifiedId = $this->createTestApplication('VERIFIED', $beneficiaryId, $hamletId, now());
        $migration->down();

        $downStatuses = [
            'RETURNED_WITH_NOTES' => 'RETURNED_WITH_NOTES',
            'FORWARDED_TO_VILLAGE' => 'FORWARDED_TO_VILLAGE',
            'VILLAGE_REVIEW' => 'FORWARDED_TO_VILLAGE',
            'APPROVED' => 'APPROVED',
            'FUNDING_ALLOCATED' => 'APPROVED',
            'PROCUREMENT_IN_PROGRESS' => 'APPROVED',
            'READY_FOR_HANDOVER' => 'APPROVED',
            'COMPLETED' => 'APPROVED',
        ];
        foreach ($downStatuses as $legacyStatus => $expectedStatus) {
            $this->assertSame($expectedStatus, DB::table('applications')->find($applicationIds[$legacyStatus])->status);
        }
        $this->assertSame('APPROVED', DB::table('applications')->find($newVerifiedId)->status);
        $this->assertNull(DB::table('applications')->find($draftId)->deleted_at);
        $this->assertSame('DRAFT', DB::table('applications')->find($unmappedDraftId)->status);

        $downRecommendations = [
            'LAYAK' => 'LAYAK',
            'DIKEMBALIKAN' => 'DIKEMBALIKAN',
            'TIDAK_LAYAK' => 'TIDAK_LAYAK',
        ];
        foreach ($downRecommendations as $oldValue => $expectedValue) {
            $this->assertSame(
                $expectedValue,
                DB::table('verifications')->find($recommendationIds[$oldValue])->recommendation
            );
        }
    }

    private function createTestApplication(string $status, int $beneficiaryId, int $hamletId, mixed $submittedAt): int
    {
        return DB::table('applications')->insertGetId([
            'ticket_number' => 'SPJ-TEST-' . uniqid(),
            'beneficiary_id' => $beneficiaryId,
            'hamlet_id' => $hamletId,
            'reporter_relationship' => 'Diri Sendiri',
            'assistance_type' => 'RTLH',
            'status' => $status,
            'submitted_at' => $submittedAt,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
