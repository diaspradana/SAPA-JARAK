<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LEGACY_STATUSES = [
        'DRAFT',
        'SUBMITTED',
        'WAITING_KASUN_VERIFICATION',
        'KASUN_VERIFICATION',
        'RETURNED_WITH_NOTES',
        'FORWARDED_TO_VILLAGE',
        'VILLAGE_REVIEW',
        'REJECTED',
        'APPROVED',
        'FUNDING_ALLOCATED',
        'PROCUREMENT_IN_PROGRESS',
        'READY_FOR_HANDOVER',
        'COMPLETED',
    ];

    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->boolean('is_on_behalf')->default(false);
            $table->text('status_note')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();

            $table->integer('priority_score')->nullable()->default(0)->change();
            $table->string('urgency_level', 20)->nullable()->default('SEDANG')->change();
            $table->timestamp('approved_at')->nullable()->change();
            $table->timestamp('completed_at')->nullable()->change();
            $table->dateTime('survey_scheduled_at')->nullable()->change();
            $table->string('status', 32)->default('SUBMITTED')->change();
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropColumn(['is_on_behalf', 'status_note', 'latitude', 'longitude']);
            $table->enum('status', self::LEGACY_STATUSES)->default('SUBMITTED')->change();
            $table->integer('priority_score')->default(0)->change();
            $table->string('urgency_level', 20)->default('SEDANG')->change();
        });
    }
};
