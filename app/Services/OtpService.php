<?php

namespace App\Services;

use App\Models\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class OtpService
{
    private const EXPIRES_MINUTES = 10;
    private const MAX_ATTEMPTS = 5;

    public function __construct(
        private WhatsAppNotificationService $whatsappService
    ) {
    }

    /**
     * @return array{notification: Notification, code: string}
     */
    public function issue(string $phone, ?string $name = null): array
    {
        $code = (string) random_int(100000, 999999);
        $notification = $this->whatsappService->sendOtp($phone, $code, $name);

        if (in_array($notification->status, ['SENT', 'QUEUED'], true)) {
            Notification::query()
                ->where('recipient_phone', $phone)
                ->where('event_type', 'OTP_VERIFICATION')
                ->where('id', '<>', $notification->id)
                ->whereNotNull('otp_code')
                ->update(['otp_code' => null]);
        }

        return ['notification' => $notification, 'code' => $code];
    }

    public function reserve(string $phone, string $code): ?int
    {
        return DB::transaction(function () use ($phone, $code): ?int {
            $notification = $this->activeOtpQuery($phone)
                ->lockForUpdate()
                ->first();

            if (!$notification) {
                return null;
            }

            $limiterKey = $this->attemptLimiterKey($notification->id);
            if (RateLimiter::tooManyAttempts($limiterKey, self::MAX_ATTEMPTS)) {
                $notification->otp_code = null;
                $notification->save();
                return null;
            }

            if (!hash_equals($notification->otp_code, $this->hash($code))) {
                $attempts = RateLimiter::hit($limiterKey, self::EXPIRES_MINUTES * 60);
                if ($attempts >= self::MAX_ATTEMPTS) {
                    $notification->otp_code = null;
                    $notification->save();
                }

                return null;
            }

            return (int) $notification->id;
        });
    }

    public function consume(int $notificationId, string $phone, string $code): void
    {
        $notification = Notification::query()
            ->whereKey($notificationId)
            ->where('recipient_phone', $phone)
            ->where('event_type', 'OTP_VERIFICATION')
            ->whereIn('status', ['SENT', 'QUEUED'])
            ->whereNotNull('otp_code')
            ->where('otp_expires_at', '>', now())
            ->lockForUpdate()
            ->first();

        if (!$notification || !hash_equals($notification->otp_code, $this->hash($code))) {
            throw ValidationException::withMessages([
                'otp_code' => 'Kode OTP tidak valid atau sudah kedaluwarsa.',
            ]);
        }

        $notification->otp_code = null;
        $notification->save();
        RateLimiter::clear($this->attemptLimiterKey($notification->id));
    }

    public function isTestingBypass(string $code): bool
    {
        return app()->environment('testing') && $code === '123456';
    }

    private function activeOtpQuery(string $phone)
    {
        return Notification::query()
            ->where('recipient_phone', $phone)
            ->where('event_type', 'OTP_VERIFICATION')
            ->whereIn('status', ['SENT', 'QUEUED'])
            ->whereNotNull('otp_code')
            ->where('otp_expires_at', '>', now())
            ->latest('id');
    }

    private function hash(string $code): string
    {
        $key = (string) config('app.key');
        if ($key === '') {
            throw new \RuntimeException('APP_KEY harus dikonfigurasi untuk verifikasi OTP.');
        }

        return hash_hmac('sha256', $code, $key);
    }

    private function attemptLimiterKey(int $notificationId): string
    {
        return "otp-attempts:{$notificationId}";
    }
}
