<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('verifications', function (Blueprint $table) {
            $table->json('answers')->nullable();
            $table->timestamp('surveyed_at')->nullable();

            $table->integer('calculated_score')->nullable()->default(0)->change();
            $table->json('parameters_checklist')->nullable()->change();
            $table->text('signature_svg')->nullable()->change();
            $table->enum('verification_level', ['KASUN', 'DESA', 'MUSDES'])->nullable()->default('KASUN')->change();
            $table->string('recommendation', 32)->default('LAYAK_DITERUSKAN')->change();
        });
    }

    public function down(): void
    {
        Schema::table('verifications', function (Blueprint $table) {
            $table->dropColumn(['answers', 'surveyed_at']);
            $table->integer('calculated_score')->default(0)->change();
            $table->enum('recommendation', ['LAYAK', 'DIKEMBALIKAN', 'TIDAK_LAYAK'])->default('LAYAK')->change();
            $table->enum('verification_level', ['KASUN', 'DESA', 'MUSDES'])->default('KASUN')->change();
        });
    }
};
