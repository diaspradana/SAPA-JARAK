<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\ForwardTargetType;
use App\Jobs\SendForwardingEmail;
use App\Models\Application;
use App\Models\ApplicationForwarding;
use App\Models\AuditLog;
use App\Models\ForwardTarget;
use App\Models\Setting;
use App\Models\User;
use App\Support\LetterNumberFormat;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class ApplicationForwardingService
{
    public function __construct(
        private ApplicationService $applications,
        private PackagePdfService $pdfs,
        private WhatsAppNotificationService $whatsapp
    ) {
    }

    /**
     * @param array<string, mixed> $data
     * @return array{application: Application, forwarding: ApplicationForwarding, images_skipped: bool, message: string}
     */
    public function forward(Application $application, User $actor, array $data): array
    {
        $storedPath = null;
        $changedMainStatus = false;

        try {
            $result = DB::transaction(function () use (
                $application,
                $actor,
                $data,
                &$storedPath,
                &$changedMainStatus
            ): array {
                $application = Application::query()
                    ->lockForUpdate()
                    ->with(['beneficiary', 'hamlet', 'documents', 'verifications.verifier'])
                    ->findOrFail($application->id);
                $oldStatus = $application->status;

                if ($oldStatus === ApplicationStatus::VERIFIED) {
                    $changedMainStatus = true;
                } elseif (
                    $oldStatus !== ApplicationStatus::FORWARDED
                    || !$this->applications->canForwardAgain($application)
                ) {
                    throw ValidationException::withMessages([
                        'status' => 'Penerusan hanya dapat dilakukan pada pengajuan berstatus VERIFIED atau FORWARDED.',
                    ]);
                }

                $setting = Setting::query()
                    ->where('key', 'letter.number_format')
                    ->lockForUpdate()
                    ->first();
                if ($setting === null) {
                    throw ValidationException::withMessages([
                        'letter_number' => 'Format nomor surat belum dikonfigurasi pada pengaturan letter.',
                    ]);
                }

                $target = null;
                if (!empty($data['forward_target_id'])) {
                    $target = ForwardTarget::query()
                        ->lockForUpdate()
                        ->findOrFail($data['forward_target_id']);
                    $this->assertTargetSupportsApplication($target, $application);
                    $forwardedToName = $target->name;
                } else {
                    $forwardedToName = trim((string) $data['forwarded_to_name']);
                }

                if ($oldStatus === ApplicationStatus::FORWARDED) {
                    $sameTargetWasUsed = $application->forwardings()
                        ->get(['forward_target_id', 'forwarded_to_name'])
                        ->contains(function (ApplicationForwarding $previous) use ($target, $forwardedToName): bool {
                            return ($target !== null
                                    && (int) $previous->forward_target_id === (int) $target->id)
                                || mb_strtolower(trim((string) $previous->forwarded_to_name))
                                    === mb_strtolower(trim($forwardedToName));
                        });

                    if ($sameTargetWasUsed) {
                        throw ValidationException::withMessages([
                            'forward_target_id' => 'Penerusan ulang harus ditujukan ke dinas yang berbeda.',
                        ]);
                    }
                }

                $letterNumber = isset($data['letter_number']) && trim((string) $data['letter_number']) !== ''
                    ? trim((string) $data['letter_number'])
                    : $this->generateLetterNumber((string) $setting->value);

                if (
                    ApplicationForwarding::query()
                        ->where('letter_number', $letterNumber)
                        ->exists()
                ) {
                    throw ValidationException::withMessages([
                        'letter_number' => 'Nomor surat tersebut sudah pernah digunakan.',
                    ]);
                }

                $email = trim((string) ($data['email_override'] ?? $target?->email ?? ''));
                $sendEmail = (bool) $data['send_email'] && $email !== '';
                $sentVia = $sendEmail ? 'EMAIL' : 'MANUAL';
                $pdf = $this->pdfs->render(
                    $application,
                    $forwardedToName,
                    $letterNumber,
                    false
                );

                $storedPath = sprintf(
                    'private/packages/%d/%s.pdf',
                    $application->id,
                    \Illuminate\Support\Str::uuid()
                );
                $disk = Storage::disk('private_documents');
                if (!$disk->put($storedPath, $pdf['bytes'])) {
                    throw new RuntimeException('Paket PDF tidak dapat disimpan ke disk privat.');
                }

                $forwarding = ApplicationForwarding::create([
                    'application_id' => $application->id,
                    'forward_target_id' => $target?->id,
                    'forwarded_to_name' => $forwardedToName,
                    'letter_number' => $letterNumber,
                    'sent_via' => $sentVia,
                    'email_status' => $sendEmail ? 'PENDING' : null,
                    'email_error' => null,
                    'sent_to_email' => $sendEmail ? $email : null,
                    'email_attempts' => $sendEmail ? 1 : 0,
                    'sent_at' => now(),
                    'sent_by' => $actor->id,
                    'package_pdf_path' => $storedPath,
                    'dinas_status' => 'NONE',
                ]);

                if ($changedMainStatus) {
                    $this->applications->transition(
                        $application,
                        ApplicationStatus::FORWARDED,
                        $actor->name,
                        [
                            'actor_user_id' => $actor->id,
                            'forwarding_id' => $forwarding->id,
                            'letter_number' => $letterNumber,
                        ]
                    );
                }

                AuditLog::create([
                    'application_id' => $application->id,
                    'user_id' => $actor->id,
                    'actor_name' => $actor->name,
                    'action' => $changedMainStatus ? 'APPLICATION_FORWARDED' : 'APPLICATION_REFORWARDED',
                    'entity_type' => ApplicationForwarding::class,
                    'entity_id' => $forwarding->id,
                    'old_values' => ['status' => $oldStatus?->value],
                    'new_values' => [
                        'status' => $changedMainStatus
                            ? ApplicationStatus::FORWARDED->value
                            : ApplicationStatus::FORWARDED->value,
                        'forwarding_id' => $forwarding->id,
                        'letter_number' => $letterNumber,
                        'sent_via' => $sentVia,
                        'images_skipped' => $pdf['images_skipped'],
                    ],
                    'ip_address' => request()->ip(),
                    'user_agent' => request()->userAgent(),
                ]);

                return [
                    'application' => $application->refresh(),
                    'forwarding' => $forwarding,
                    'images_skipped' => $pdf['images_skipped'],
                    'should_send_email' => $sendEmail,
                    'changed_main_status' => $changedMainStatus,
                ];
            });
        } catch (Throwable $exception) {
            if ($storedPath !== null) {
                try {
                    Storage::disk('private_documents')->delete($storedPath);
                } catch (Throwable $cleanupException) {
                    Log::critical('Gagal menghapus PDF privat setelah penerusan dibatalkan.', [
                        'exception_class' => $cleanupException::class,
                    ]);
                }
            }

            throw $exception;
        }

        if ($result['should_send_email']) {
            $this->dispatchEmail($result['forwarding']);
            $result['forwarding']->refresh();
        }

        if ($result['changed_main_status']) {
            try {
                $this->whatsapp->notifyStatusChange(
                    $result['application'],
                    ApplicationStatus::FORWARDED->value
                );
            } catch (Throwable $exception) {
                Log::warning('Penerusan tercatat, tetapi notifikasi WhatsApp gagal.', [
                    'application_id' => $result['application']->id,
                    'exception_class' => $exception::class,
                ]);
            }
        }

        $message = match ($result['forwarding']->sent_via?->value) {
            'EMAIL' => match ($result['forwarding']->email_status) {
                'SENT' => 'Pengajuan diteruskan dan email berhasil dikirim.',
                'FAILED' => 'Pengajuan diteruskan, tetapi email gagal dikirim. Petugas dapat mencoba kirim ulang.',
                default => 'Pengajuan diteruskan; email sedang diproses.',
            },
            default => 'Penerusan tercatat. Unduh PDF dan kirimkan ke dinas secara manual.',
        };

        return [
            'application' => $result['application'],
            'forwarding' => $result['forwarding'],
            'images_skipped' => $result['images_skipped'],
            'message' => $message,
        ];
    }

    public function resendEmail(
        Application $application,
        ApplicationForwarding $forwarding,
        User $actor
    ): ApplicationForwarding {
        $forwarding = DB::transaction(function () use ($application, $forwarding, $actor): ApplicationForwarding {
            $forwarding = ApplicationForwarding::query()
                ->lockForUpdate()
                ->findOrFail($forwarding->id);

            if ((int) $forwarding->application_id !== (int) $application->id) {
                abort(404);
            }

            if (!in_array($forwarding->email_status, ['FAILED', 'PENDING'], true)) {
                throw ValidationException::withMessages([
                    'email_status' => 'Email hanya dapat dikirim ulang bila statusnya FAILED atau PENDING.',
                ]);
            }

            if ($forwarding->email_attempts >= 3) {
                throw ValidationException::withMessages([
                    'email_status' => 'Batas tiga kali percobaan email telah tercapai.',
                ]);
            }

            if (!$forwarding->sent_to_email) {
                throw ValidationException::withMessages([
                    'email_status' => 'Alamat tujuan email tidak tersedia untuk penerusan ini.',
                ]);
            }

            $oldValues = [
                'email_status' => $forwarding->email_status,
                'email_attempts' => $forwarding->email_attempts,
            ];
            $forwarding->forceFill([
                'email_status' => 'PENDING',
                'email_error' => null,
                'email_attempts' => $forwarding->email_attempts + 1,
            ])->save();

            AuditLog::create([
                'application_id' => $application->id,
                'user_id' => $actor->id,
                'actor_name' => $actor->name,
                'action' => 'FORWARDING_EMAIL_RESEND_REQUESTED',
                'entity_type' => ApplicationForwarding::class,
                'entity_id' => $forwarding->id,
                'old_values' => $oldValues,
                'new_values' => [
                    'email_status' => 'PENDING',
                    'email_attempts' => $forwarding->email_attempts,
                ],
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);

            return $forwarding;
        });

        $this->dispatchEmail($forwarding);

        return $forwarding->refresh();
    }

    public function updateDinasStatus(
        Application $application,
        int $forwardingId,
        string $dinasStatus,
        ?string $note,
        User $actor
    ): ApplicationForwarding {
        return DB::transaction(function () use (
            $application,
            $forwardingId,
            $dinasStatus,
            $note,
            $actor
        ): ApplicationForwarding {
            $forwarding = ApplicationForwarding::query()
                ->lockForUpdate()
                ->findOrFail($forwardingId);

            if ((int) $forwarding->application_id !== (int) $application->id) {
                abort(404);
            }

            $oldStatus = $forwarding->dinas_status?->value;
            $oldNote = $forwarding->dinas_status_note;
            $forwarding->dinas_status = $dinasStatus;
            if ($note !== null && trim($note) !== '') {
                $entry = sprintf(
                    '[%s | %s] %s',
                    now()->format('Y-m-d H:i:s'),
                    $actor->name,
                    trim($note)
                );
                $forwarding->dinas_status_note = trim((string) $oldNote) === ''
                    ? $entry
                    : $oldNote . "\n" . $entry;
            }
            $forwarding->save();

            AuditLog::create([
                'application_id' => $application->id,
                'user_id' => $actor->id,
                'actor_name' => $actor->name,
                'action' => 'DINAS_STATUS_UPDATED',
                'entity_type' => ApplicationForwarding::class,
                'entity_id' => $forwarding->id,
                'old_values' => [
                    'dinas_status' => $oldStatus,
                    'dinas_status_note' => $oldNote,
                ],
                'new_values' => [
                    'dinas_status' => $dinasStatus,
                    'dinas_status_note' => $forwarding->dinas_status_note,
                ],
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);

            return $forwarding;
        });
    }

    private function generateLetterNumber(string $format): string
    {
        $error = LetterNumberFormat::error($format);
        if ($error !== null) {
            throw ValidationException::withMessages(['letter_number' => $error]);
        }

        $now = now();
        $startOfYear = $now->copy()->startOfYear();
        $endOfYear = $now->copy()->endOfYear();
        $sequence = ApplicationForwarding::query()
            ->whereBetween('sent_at', [$startOfYear, $endOfYear])
            ->count() + 1;

        do {
            $letterNumber = LetterNumberFormat::format($format, $sequence, $now);
            $exists = ApplicationForwarding::query()
                ->where('letter_number', $letterNumber)
                ->exists();
            if ($exists) {
                $sequence++;
            }
        } while ($exists);

        return $letterNumber;
    }

    private function assertTargetSupportsApplication(ForwardTarget $target, Application $application): void
    {
        if (!$target->is_active) {
            throw ValidationException::withMessages([
                'forward_target_id' => 'Dinas tujuan tidak aktif.',
            ]);
        }

        if (
            $target->serves_type !== ForwardTargetType::BOTH
            && $target->serves_type?->value !== $application->assistance_type?->value
        ) {
            throw ValidationException::withMessages([
                'forward_target_id' => 'Dinas tujuan tidak melayani jenis bantuan ini.',
            ]);
        }
    }

    private function dispatchEmail(ApplicationForwarding $forwarding): void
    {
        try {
            SendForwardingEmail::dispatch($forwarding->id);
        } catch (Throwable $exception) {
            $forwarding->forceFill([
                'email_status' => 'FAILED',
                'email_error' => 'Email gagal dijadwalkan; silakan coba lagi.',
            ])->save();
            Log::warning('Email penerusan tidak dapat dijadwalkan.', [
                'forwarding_id' => $forwarding->id,
                'exception_class' => $exception::class,
            ]);
        }
    }
}
