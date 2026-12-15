<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = [
        'priority_score',
        'urgency_level',
        'approved_at',
        'completed_at',
        'survey_scheduled_at',
    ];

    public function up(): void
    {
        $this->dropColumns('applications', self::COLUMNS);
    }

    public function down(): void
    {
        $this->addColumn('priority_score', fn (Blueprint $table) => $table->integer('priority_score')->nullable()->default(0));
        $this->addColumn('urgency_level', fn (Blueprint $table) => $table->string('urgency_level', 20)->nullable()->default('SEDANG'));
        $this->addColumn('approved_at', fn (Blueprint $table) => $table->timestamp('approved_at')->nullable());
        $this->addColumn('completed_at', fn (Blueprint $table) => $table->timestamp('completed_at')->nullable());
        $this->addColumn('survey_scheduled_at', fn (Blueprint $table) => $table->dateTime('survey_scheduled_at')->nullable());
    }

    private function dropColumns(string $table, array $columns): void
    {
        $pretending = DB::connection()->pretending();
        if (!$pretending && !Schema::hasTable($table)) {
            return;
        }

        foreach ($columns as $column) {
            if ($pretending || Schema::hasColumn($table, $column)) {
                Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dropColumn($column));
            }
        }
    }

    private function addColumn(string $column, Closure $definition): void
    {
        if (Schema::hasTable('applications') && !Schema::hasColumn('applications', $column)) {
            Schema::table('applications', $definition);
        }
    }
};
