<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $pretending = DB::connection()->pretending();

        foreach (['assistances', 'procurements', 'handovers', 'fundings'] as $table) {
            if ($pretending || Schema::hasTable($table)) {
                Schema::drop($table);
            }
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('assistances')) {
            Schema::create('assistances', function (Blueprint $table) {
                $table->id();
                $table->foreignId('application_id')->nullable()->constrained('applications')->cascadeOnDelete();
                $table->string('item_name')->nullable();
                $table->text('specification')->nullable();
                $table->integer('quantity')->nullable()->default(1);
                $table->string('unit', 30)->nullable()->default('Unit');
                $table->decimal('estimated_cost', 15, 2)->nullable()->default(0);
                $table->decimal('actual_cost', 15, 2)->nullable()->default(0);
                $table->string('vendor_name')->nullable();
                $table->enum('status', ['PENDING', 'ORDERED', 'RECEIVED', 'DISTRIBUTED'])->nullable()->default('PENDING');
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('procurements')) {
            Schema::create('procurements', function (Blueprint $table) {
                $table->id();
                $table->foreignId('application_id')->nullable()->constrained('applications')->cascadeOnDelete();
                $table->json('rab_items')->nullable();
                $table->decimal('total_rab', 15, 2)->nullable()->default(0);
                $table->integer('progress_percentage')->nullable()->default(0);
                $table->string('contractor_or_vendor')->nullable();
                $table->text('field_notes')->nullable();
                $table->date('start_date')->nullable();
                $table->date('completion_date')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('handovers')) {
            Schema::create('handovers', function (Blueprint $table) {
                $table->id();
                $table->foreignId('application_id')->nullable()->constrained('applications')->cascadeOnDelete();
                $table->string('bast_number', 60)->nullable()->unique();
                $table->date('handover_date')->nullable();
                $table->string('recipient_name')->nullable();
                $table->foreignId('official_id')->nullable()->constrained('users')->nullOnDelete();
                $table->text('signature_recipient_svg')->nullable();
                $table->text('signature_official_svg')->nullable();
                $table->string('handover_photo_path')->nullable();
                $table->text('notes')->nullable();
                $table->boolean('is_published_to_transparency')->nullable()->default(true);
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('fundings')) {
            Schema::create('fundings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('application_id')->nullable()->constrained('applications')->cascadeOnDelete();
                $table->enum('source', [
                    'APBDES_DANA_DESA',
                    'BKK_KABUPATEN',
                    'DINSOS_KEDIRI',
                    'BAZNAS_KEDIRI',
                    'SWADAYA_WARGA',
                ])->nullable()->default('APBDES_DANA_DESA');
                $table->string('fiscal_year', 4)->nullable()->default('2026');
                $table->string('account_code', 50)->nullable();
                $table->decimal('allocated_budget', 15, 2)->nullable()->default(0);
                $table->decimal('realized_budget', 15, 2)->nullable()->default(0);
                $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('approved_at')->nullable();
                $table->enum('status', ['PLANNED', 'ALLOCATED', 'DISBURSED', 'RECONCILED'])->nullable()->default('ALLOCATED');
                $table->timestamps();
            });
        }
    }
};
