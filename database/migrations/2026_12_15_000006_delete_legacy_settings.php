<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SETTINGS = [
        'scoring.disability_weights' => ['group' => 'scoring', 'type' => 'json'],
        'scoring.high_urgency_threshold' => ['group' => 'scoring', 'type' => 'integer'],
        'scoring.minimum_passing_score' => ['group' => 'scoring', 'type' => 'integer'],
        'scoring.rtlh_weights' => ['group' => 'scoring', 'type' => 'json'],
        'transparency.data_retention_years' => ['group' => 'transparency', 'type' => 'integer'],
        'transparency.open_ledger_enabled' => ['group' => 'transparency', 'type' => 'boolean'],
        'transparency.privacy_masking_enabled' => ['group' => 'transparency', 'type' => 'boolean'],
        'village.active_budget_year' => ['group' => 'village', 'type' => 'integer'],
    ];

    public function up(): void
    {
        if (DB::connection()->pretending() || Schema::hasTable('settings')) {
            DB::table('settings')->whereIn('key', array_keys(self::SETTINGS))->delete();
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('settings')) {
            return;
        }

        // Production values must be restored from the database backup; this only restores empty defaults.
        $rows = [];
        foreach (self::SETTINGS as $key => $metadata) {
            $rows[] = [
                'key' => $key,
                'value' => '',
                'group' => $metadata['group'],
                'type' => $metadata['type'],
            ];
        }

        DB::table('settings')->insertOrIgnore($rows);
    }
};
