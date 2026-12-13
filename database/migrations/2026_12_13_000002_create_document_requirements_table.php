<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_requirements', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['RTLH', 'DISABILITAS']);
            $table->string('doc_type');
            $table->string('label');
            $table->boolean('is_required')->default(true);
            $table->string('alternative_group')->nullable();
            $table->unsignedInteger('max_files')->default(1);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_requirements');
    }
};
