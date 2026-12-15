<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $key = (string) config('app.key');
        if ($key === '') {
            throw new \RuntimeException('APP_KEY wajib tersedia untuk mengubah OTP lama menjadi hash.');
        }

        Schema::table('notifications', function (Blueprint $table) {
            $table->string('otp_code', 64)->nullable()->change();
        });

        DB::table('notifications')
            ->where('event_type', 'OTP_VERIFICATION')
            ->orderBy('id')
            ->chunkById(100, function ($notifications) use ($key): void {
                foreach ($notifications as $notification) {
                    $otpCode = $notification->otp_code;
                    $hashedCode = $otpCode;
                    if ($otpCode !== null && !preg_match('/\A[a-f0-9]{64}\z/i', $otpCode)) {
                        $hashedCode = hash_hmac('sha256', $otpCode, $key);
                    }

                    $message = preg_replace('/\*\d{6}\*/', '*[disamarkan]*', $notification->message);
                    if ($otpCode !== null) {
                        $message = str_replace($otpCode, '[disamarkan]', $message);
                    }

                    DB::table('notifications')
                        ->where('id', $notification->id)
                        ->update([
                            'otp_code' => $hashedCode,
                            'message' => $message,
                        ]);
                }
            });
    }

    public function down(): void
    {
        DB::table('notifications')
            ->where('event_type', 'OTP_VERIFICATION')
            ->whereNotNull('otp_code')
            ->update(['otp_code' => null]);

        Schema::table('notifications', function (Blueprint $table) {
            $table->string('otp_code', 10)->nullable()->change();
        });
    }
};
