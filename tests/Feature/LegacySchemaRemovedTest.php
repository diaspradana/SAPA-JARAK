<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class LegacySchemaRemovedTest extends TestCase
{
    use RefreshDatabase;

    public function test_legacy_tables_and_columns_are_absent_while_required_schema_remains(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());

        $this->assertLegacySchemaRemoved();

        foreach ([
            'applications' => ['assistance_details', 'deleted_at', 'submitted_at', 'verified_at'],
            'verifications' => ['application_id', 'answers', 'recommendation', 'notes', 'surveyed_at'],
            'documents' => ['application_id', 'document_type', 'file_path', 'description', 'file_size', 'mime_type'],
            'notifications' => ['otp_code', 'otp_expires_at'],
        ] as $table => $columns) {
            $this->assertTrue(Schema::hasTable($table), "Expected retained table {$table}.");
            foreach ($columns as $column) {
                $this->assertTrue(Schema::hasColumn($table, $column), "Expected retained column {$table}.{$column}.");
            }
        }

        $this->assertTrue(Schema::hasTable('application_forwardings'));
    }

    public function test_last_five_migrations_can_be_rolled_back_and_rerun_on_sqlite(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());

        $this->artisan('migrate:rollback', ['--step' => 5, '--force' => true])
            ->assertExitCode(0);

        foreach (['assistances', 'fundings', 'procurements', 'handovers'] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Rollback should restore empty table {$table}.");
        }
        foreach ([
            'applications' => ['priority_score', 'urgency_level', 'approved_at', 'completed_at', 'survey_scheduled_at'],
            'verifications' => ['calculated_score', 'parameters_checklist', 'signature_svg', 'verification_level'],
            'documents' => ['visibility', 'public_file_path', 'blur_status', 'faces_detected', 'public_file_size'],
        ] as $table => $columns) {
            foreach ($columns as $column) {
                $this->assertTrue(Schema::hasColumn($table, $column), "Rollback should restore {$table}.{$column}.");
            }
        }
        $this->assertTrue(Schema::hasIndex('documents', 'documents_blur_status_index'));

        $this->artisan('migrate', ['--force' => true])
            ->assertExitCode(0);

        $this->assertLegacySchemaRemoved();
    }

    private function assertLegacySchemaRemoved(): void
    {
        foreach (['assistances', 'fundings', 'procurements', 'handovers'] as $table) {
            $this->assertFalse(Schema::hasTable($table), "Legacy table {$table} should be absent.");
        }

        foreach ([
            'applications' => ['priority_score', 'urgency_level', 'approved_at', 'completed_at', 'survey_scheduled_at'],
            'verifications' => ['calculated_score', 'parameters_checklist', 'signature_svg', 'verification_level'],
            'documents' => ['visibility', 'public_file_path', 'blur_status', 'faces_detected', 'public_file_size'],
        ] as $table => $columns) {
            foreach ($columns as $column) {
                $this->assertFalse(Schema::hasColumn($table, $column), "Legacy column {$table}.{$column} should be absent.");
            }
        }

        foreach ([
            'scoring.disability_weights',
            'scoring.high_urgency_threshold',
            'scoring.minimum_passing_score',
            'scoring.rtlh_weights',
            'transparency.data_retention_years',
            'transparency.open_ledger_enabled',
            'transparency.privacy_masking_enabled',
            'village.active_budget_year',
        ] as $key) {
            $this->assertDatabaseMissing('settings', ['key' => $key]);
        }
    }
}
