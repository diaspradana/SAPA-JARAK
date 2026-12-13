<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('application_forwardings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('application_id')->constrained('applications')->cascadeOnDelete();
            $table->foreignId('forward_target_id')->nullable()->constrained('forward_targets')->nullOnDelete();
            $table->string('forwarded_to_name');
            $table->string('letter_number');
            $table->enum('sent_via', ['EMAIL', 'MANUAL']);
            $table->timestamp('sent_at');
            $table->foreignId('sent_by')->constrained('users');
            $table->string('package_pdf_path');
            $table->enum('dinas_status', ['NONE', 'RECEIVED', 'IN_PROCESS', 'APPROVED', 'REJECTED'])->default('NONE');
            $table->text('dinas_status_note')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('application_forwardings');
    }
};
