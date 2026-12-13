<?php

namespace App\Services;

use App\Models\Application;
use App\Models\Notification;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsAppNotificationService
{
    /**
     * Send OTP Verification WhatsApp Message.
     */
    public function sendOtp(string $phone, string $otpCode, ?string $recipientName = null): Notification
    {
        $key = (string) config('app.key');
        if ($key === '') {
            throw new \RuntimeException('APP_KEY harus dikonfigurasi untuk menyimpan hash OTP.');
        }

        $message = "*SAPA-JARAK — PEMERINTAH DESA JARAK*\n\n"
                 . "Kode verifikasi (OTP) pengajuan bantuan Anda:\n"
                 . "*{$otpCode}*\n\n"
                 . "Gunakan kode ini untuk menyelesaikan permohonan. Kode berlaku selama 10 menit. Jangan berikan kode ini kepada orang lain.";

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
        $name = $application->reporter_name ?? 'Warga';
        $type = $application->assistance_type?->label() ?? 'Bantuan';
        $message = "*SAPA-JARAK — PENGAJUAN DITERIMA*\n\n"
                 . "Yth. Bpk/Ibu *{$name}*, pengajuan {$type} Anda telah diterima.\n"
                 . "Nomor tiket: *{$application->ticket_number}*.\n"
                 . "Simpan nomor tiket untuk melihat status pengajuan.";

        return $this->dispatchMessage(
            (string) $application->reporter_phone,
            $name,
            'APPLICATION_RECEIVED',
            $message,
            $application->id
        );
    }

    /**
     * Send status update notification.
     */
    public function notifyStatusChange(Application $application, string $newStatus, ?string $customNotes = null): Notification
    {
        $phone = $application->reporter_phone ?? ($application->beneficiary->phone ?? '081234567890');
        $name = $application->reporter_name ?? $application->beneficiary->name;
        $ticket = $application->ticket_number;
        $type = $application->assistance_type?->label() ?? 'Bantuan';

        $statusText = match ($newStatus) {
            'SUBMITTED' => 'Pengajuan diterima',
            'SURVEYED' => 'Survei lapangan selesai',
            'NEEDS_COMPLETION' => 'Memerlukan kelengkapan',
            'VERIFIED' => 'Terverifikasi oleh Pemerintah Desa',
            'FORWARDED' => 'Diteruskan ke dinas',
            'REJECTED' => 'Pengajuan ditolak',
            default => $newStatus,
        };

        $message = "*SAPA-JARAK — UPDATE STATUS PENGAJUAN*\n\n"
                 . "Yth. Bpk/Ibu *{$name}*,\n"
                 . "Pengajuan *{$type}* Anda dengan tiket:\n"
                 . "*{$ticket}*\n\n"
                 . "Status Saat Ini: *{$statusText}*\n";

        if (!empty($customNotes)) {
            $message .= "Catatan Petugas: {$customNotes}\n";
        }

        $message .= "\nLacak perkembangan real-time di website SAPA-JARAK: " . config('app.url') . "/lacak";

        return $this->dispatchMessage($phone, $name, 'STATUS_CHANGED', $message, $application->id);
    }

    /**
     * Internal dispatcher supporting simulation mode or external gateway API.
     */
    protected function dispatchMessage(
        string $phone,
        ?string $name,
        string $eventType,
        string $message,
        ?int $applicationId = null,
        ?string $otpCodeHash = null,
        ?string $storedMessage = null
    ): Notification
    {
        $simulation = (bool) config('services.whatsapp.simulation', false);
        $status = 'FAILED';
        $sentAt = null;

        if ($simulation && app()->environment('production')) {
            throw new \LogicException('Mode simulasi WhatsApp tidak boleh aktif di production.');
        }

        if ($simulation) {
            $status = 'QUEUED';
        } else {
            $token = trim((string) config('services.whatsapp.token', ''));
            $url = trim((string) config('services.whatsapp.url', ''));
            if ($token === '' || $url === '') {
                Log::error('WhatsApp gateway URL or API token is not configured.');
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
                        Log::warning('WhatsApp gateway rejected the message.', [
                            'http_status' => $response->status(),
                            'provider_accepted' => $response->json('status'),
                        ]);
                    }
                } catch (ConnectionException $exception) {
                    Log::error('WhatsApp gateway connection failed.', [
                        'exception' => $exception->getMessage(),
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
            'otp_code' => $otpCodeHash,
            'otp_expires_at' => $otpCodeHash ? now()->addMinutes(10) : null,
            'sent_at' => $sentAt,
        ]);
    }
}
