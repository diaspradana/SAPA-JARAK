<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('application_forwardings', function (Blueprint $table) {
            $table->string('email_status', 16)->nullable()->after('sent_via');
            $table->string('email_error', 500)->nullable()->after('email_status');
            $table->string('sent_to_email')->nullable()->after('email_error');
            $table->unsignedTinyInteger('email_attempts')->default(0)->after('sent_to_email');
        });
    }

    public function down(): void
    {
        Schema::table('application_forwardings', function (Blueprint $table) {
            $table->dropColumn([
                'email_status',
                'email_error',
                'sent_to_email',
                'email_attempts',
            ]);
        });
    }
};
