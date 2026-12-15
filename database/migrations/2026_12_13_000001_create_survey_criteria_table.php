<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('survey_criteria', function (Blueprint $table) {
            $table->id();
            $table->enum('type', ['RTLH', 'DISABILITAS']);
            $table->string('label');
            $table->enum('input_type', ['boolean', 'select', 'text']);
            $table->json('options')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('survey_criteria');
    }
};
