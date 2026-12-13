<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const LEGACY_DOCUMENT_TYPES = [
        'FOTO_KONDISI_AWAL',
        'FOTO_SURVEI_KASUN',
        'FOTO_PROGRES_50',
        'FOTO_SELESAI_100',
        'KTP_KK',
        'SURAT_KETERANGAN_DOKTER',
        'BAST_SCAN',
        'KUITANSI_SPJ',
    ];

    public function up(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->string('document_type', 100)->change();
            $table->string('public_file_path')->nullable()->change();
            $table->string('blur_status', 20)->nullable()->change();
            $table->unsignedSmallInteger('faces_detected')->nullable()->change();
            $table->unsignedBigInteger('public_file_size')->nullable()->change();
            $table->enum('visibility', ['PUBLIC_MASKED', 'INTERNAL_ONLY'])->nullable()->default('INTERNAL_ONLY')->change();
        });
    }

    public function down(): void
    {
        Schema::table('documents', function (Blueprint $table) {
            $table->enum('document_type', self::LEGACY_DOCUMENT_TYPES)->change();
            $table->enum('visibility', ['PUBLIC_MASKED', 'INTERNAL_ONLY'])->default('INTERNAL_ONLY')->change();
        });
    }
};
