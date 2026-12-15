<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const COLUMNS = [
        'visibility',
        'public_file_path',
        'blur_status',
        'faces_detected',
        'public_file_size',
    ];

    public function up(): void
    {
        $pretending = DB::connection()->pretending();
        if (!$pretending && !Schema::hasTable('documents')) {
            return;
        }

        if (($pretending || Schema::hasColumn('documents', 'blur_status'))
            && ($pretending || Schema::hasIndex('documents', 'documents_blur_status_index'))) {
            Schema::table('documents', fn (Blueprint $table) => $table->dropIndex('documents_blur_status_index'));
        }

        foreach (self::COLUMNS as $column) {
            if ($pretending || Schema::hasColumn('documents', $column)) {
                Schema::table('documents', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }

    public function down(): void
    {
        $this->addColumn('visibility', fn (Blueprint $table) => $table->enum('visibility', ['PUBLIC_MASKED', 'INTERNAL_ONLY'])->nullable()->default('INTERNAL_ONLY'));
        $this->addColumn('public_file_path', fn (Blueprint $table) => $table->string('public_file_path')->nullable());
        $this->addColumn('blur_status', fn (Blueprint $table) => $table->string('blur_status', 20)->nullable());
        $this->addColumn('faces_detected', fn (Blueprint $table) => $table->unsignedSmallInteger('faces_detected')->nullable());
        $this->addColumn('public_file_size', fn (Blueprint $table) => $table->unsignedBigInteger('public_file_size')->nullable());

        if (Schema::hasTable('documents')
            && Schema::hasColumn('documents', 'blur_status')
            && !Schema::hasIndex('documents', 'documents_blur_status_index')) {
            Schema::table('documents', fn (Blueprint $table) => $table->index('blur_status', 'documents_blur_status_index'));
        }
    }

    private function addColumn(string $column, Closure $definition): void
    {
        if (Schema::hasTable('documents') && !Schema::hasColumn('documents', $column)) {
            Schema::table('documents', $definition);
        }
    }
};
