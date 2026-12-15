<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = [
        'calculated_score',
        'parameters_checklist',
        'signature_svg',
        'verification_level',
    ];

    public function up(): void
    {
        $this->dropColumns('verifications', self::COLUMNS);
    }

    public function down(): void
    {
        $this->addColumn('calculated_score', fn (Blueprint $table) => $table->integer('calculated_score')->nullable()->default(0));
        $this->addColumn('parameters_checklist', fn (Blueprint $table) => $table->json('parameters_checklist')->nullable());
        $this->addColumn('signature_svg', fn (Blueprint $table) => $table->text('signature_svg')->nullable());
        $this->addColumn('verification_level', fn (Blueprint $table) => $table->enum('verification_level', ['KASUN', 'DESA', 'MUSDES'])->nullable()->default('KASUN'));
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
        if (Schema::hasTable('verifications') && !Schema::hasColumn('verifications', $column)) {
            Schema::table('verifications', $definition);
        }
    }
};
