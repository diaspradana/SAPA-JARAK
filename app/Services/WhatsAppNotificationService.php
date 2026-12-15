<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Notification;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class WhatsAppNotificationService
{
    public function sendOtp(string $phone, string $otpCode, ?string $recipientName = null): Notification
    {
        $key = (string) config('app.key');
        if ($key === '') {
            throw new \RuntimeException('APP_KEY harus dikonfigurasi untuk menyimpan hash OTP.');
        }

        $message = "*SAPA-JARAK*\n"
            . "Kode verifikasi OTP Anda: *{$otpCode}*. Berlaku 10 menit. Jangan bagikan kode ini.";

        return $this->dispatchMessage(
            $phone,
            $recipientName,
            'OTP_VERIFICATION',
            $message,
            null,
            hash_hmac('sha256', $otpCode, $key),
            'Kode OTP telah dikirim melalui WhatsApp.'
        );
    }

    public function notifyApplicationReceived(Application $application): Notification
    {
        return $this->notifyApplicationEvent(
            $application,
            'APPLICATION_RECEIVED',
            "Pengajuan {$this->assistanceLabel($application)} dengan nomor tiket *{$application->ticket_number}* telah diterima."
        );
    }

    public function notifyApplicationReturned(Application $application): Notification
    {
        return $this->notifyApplicationEvent(
            $application,
            'APPLICATION_RETURNED',
            "Pengajuan {$this->assistanceLabel($application)} dengan nomor tiket *{$application->ticket_number}* perlu dilengkapi."
        );
    }

    public function notifyApplicationRejected(Application $application): Notification
    {
        return $this->notifyApplicationEvent(
            $application,
            'APPLICATION_REJECTED',
            "Pengajuan {$this->assistanceLabel($application)} dengan nomor tiket *{$application->ticket_number}* ditolak."
        );
    }

    public function notifyApplicationVerified(Application $application): Notification
    {
        return $this->notifyApplicationEvent(
            $application,
            'APPLICATION_VERIFIED',
            "Pengajuan {$this->assistanceLabel($application)} dengan nomor tiket *{$application->ticket_number}* telah diverifikasi Pemerintah Desa."
        );
    }

    public function notifyApplicationForwarded(Application $application, string $agencyName): Notification
    {
        $agencyName = trim(strip_tags($agencyName));
        $agencyName = mb_substr($agencyName, 0, 100);

        return $this->notifyApplicationEvent(
            $application,
            'APPLICATION_FORWARDED',
            "Pengajuan {$this->assistanceLabel($application)} dengan nomor tiket *{$application->ticket_number}* diteruskan ke dinas {$agencyName}."
        );
    }

    private function notifyApplicationEvent(
        Application $application,
        string $eventType,
        string $message
    ): Notification {
        $phone = (string) ($application->reporter_phone ?? $application->beneficiary?->phone ?? '');

        return $this->dispatchMessage(
            $phone,
            null,
            $eventType,
            "*SAPA-JARAK*\n{$message}",
            $application->id
        );
    }

    private function assistanceLabel(Application $application): string
    {
        return $application->assistance_type?->label() ?? 'Bantuan';
    }

    private function dispatchMessage(
        string $phone,
        ?string $name,
        string $eventType,
        string $message,
        ?int $applicationId = null,
        ?string $otpCodeHash = null,
        ?string $storedMessage = null
    ): Notification {
        $simulation = (bool) config('services.whatsapp.simulation', false);
        $status = 'FAILED';
        $sentAt = null;
        $failureReason = null;

        if ($simulation && app()->environment('production')) {
            throw new \LogicException('Mode simulasi WhatsApp tidak boleh aktif di production.');
        }

        if ($simulation) {
            $status = 'QUEUED';
        } elseif (trim((string) $phone) === '') {
            $failureReason = 'invalid_number';
        } else {
            $token = trim((string) config('services.whatsapp.token', ''));
            $url = trim((string) config('services.whatsapp.url', ''));

            if ($token === '' || $url === '') {
                $failureReason = 'gateway_not_configured';
            } else {
                try {
                    $response = Http::asMultipart()
                        ->acceptJson()
                        ->withHeaders(['Authorization' => $token])
                        ->connectTimeout(5)
                        ->timeout(20)
                        ->post($url, [
                            'target' => $phone,
                            'message' => $message,
                            'countryCode' => '62',
                        ]);

                    if ($response->successful() && filter_var($response->json('status'), FILTER_VALIDATE_BOOLEAN)) {
                        $status = 'SENT';
                        $sentAt = now();
                    } else {
                        $failureReason = 'gateway_rejected';
                        Log::warning('WhatsApp gateway rejected a message.', [
                            'http_status' => $response->status(),
                        ]);
                    }
                } catch (ConnectionException $exception) {
                    $failureReason = 'timeout';
                    Log::warning('WhatsApp gateway connection failed.', [
                        'exception_class' => $exception::class,
                    ]);
                } catch (Throwable $exception) {
                    $failureReason = 'gateway_error';
                    Log::warning('WhatsApp gateway request failed.', [
                        'exception_class' => $exception::class,
                    ]);
                }
            }
        }

        return Notification::create([
            'application_id' => $applicationId,
            'recipient_phone' => $phone,
            'recipient_name' => $name,
            'channel' => 'WHATSAPP',
            'event_type' => $eventType,
            'message' => $storedMessage ?? $message,
            'status' => $status,
            'failure_reason' => $failureReason,
            'otp_code' => $otpCodeHash,
            'otp_expires_at' => $otpCodeHash ? now()->addMinutes(10) : null,
            'sent_at' => $sentAt,
        ]);
    }
}
