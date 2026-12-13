<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\Recommendation;
use App\Models\Application;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class DesaVerificationService
{
    public function __construct(
        private ApplicationService $applications,
        private WhatsAppNotificationService $whatsapp
    ) {
    }

    /**
     * @param array{decision: string, note?: ?string} $data
     */
    public function verify(Application $application, User $actor, array $data): Application
    {
        $decision = $data['decision'];
        $note = trim((string) ($data['note'] ?? ''));

        $application = DB::transaction(function () use ($application, $actor, $decision, $note): Application {
            $application = Application::query()
                ->lockForUpdate()
                ->findOrFail($application->id);
            $oldStatus = $application->status;

            $newStatus = match ($decision) {
                'approve' => $this->approveStatus($application, $note),
                'return' => $this->returnStatus($application),
                'reject' => $this->rejectStatus($application),
                default => throw ValidationException::withMessages([
                    'decision' => 'Keputusan verifikasi tidak valid.',
                ]),
            };

            if ($note !== '') {
                $application->status_note = $this->appendDecisionNote(
                    $application->status_note,
                    $note,
                    $actor,
                    $decision
                );
                $application->save();
            }

            $this->applications->transition(
                $application,
                $newStatus,
                $actor->name,
                [
                    'decision' => $decision,
                    'old_status' => $oldStatus?->value,
                    'new_status' => $newStatus->value,
                    'actor_user_id' => $actor->id,
                ]
            );

            return $application->refresh();
        });

        try {
            match ($application->status) {
                ApplicationStatus::VERIFIED => $this->whatsapp->notifyApplicationVerified($application),
                ApplicationStatus::NEEDS_COMPLETION => $this->whatsapp->notifyApplicationReturned($application),
                ApplicationStatus::REJECTED => $this->whatsapp->notifyApplicationRejected($application),
                default => null,
            };
        } catch (Throwable $exception) {
            Log::error('Verifikasi Desa tersimpan, tetapi notifikasi WhatsApp gagal.', [
                'application_id' => $application->id,
                'exception_class' => $exception::class,
            ]);
        }

        return $application;
    }

    private function approveStatus(Application $application, string $note): ApplicationStatus
    {
        if ($application->status !== ApplicationStatus::SURVEYED) {
            $this->invalidStatus('Persetujuan hanya dapat dilakukan pada pengajuan berstatus SURVEYED.');
        }

        $latestVerification = $application->verifications()
            ->orderByDesc('surveyed_at')
            ->orderByDesc('id')
            ->first();

        if (!$latestVerification) {
            $this->invalidStatus('Pengajuan harus memiliki minimal satu hasil survei Kasun sebelum disetujui.');
        }

        if (
            $latestVerification->recommendation === Recommendation::TIDAK_LAYAK
            && $note === ''
        ) {
            throw ValidationException::withMessages([
                'note' => 'Alasan wajib diisi bila Desa menyetujui meski rekomendasi Kasun tidak layak.',
            ]);
        }

        return ApplicationStatus::VERIFIED;
    }

    private function returnStatus(Application $application): ApplicationStatus
    {
        if ($application->status !== ApplicationStatus::SURVEYED) {
            $this->invalidStatus('Pengajuan hanya dapat dikembalikan dari status SURVEYED.');
        }

        return ApplicationStatus::NEEDS_COMPLETION;
    }

    private function rejectStatus(Application $application): ApplicationStatus
    {
        if (!in_array($application->status, [
            ApplicationStatus::SURVEYED,
            ApplicationStatus::NEEDS_COMPLETION,
        ], true)) {
            $this->invalidStatus('Pengajuan hanya dapat ditolak dari status SURVEYED atau NEEDS_COMPLETION.');
        }

        return ApplicationStatus::REJECTED;
    }

    private function appendDecisionNote(
        ?string $existing,
        string $note,
        User $actor,
        string $decision
    ): string {
        $entry = sprintf(
            '[%s | %s | %s] %s',
            now()->format('Y-m-d H:i:s'),
            $actor->name,
            strtoupper($decision),
            $note
        );
        $existing = trim((string) $existing);

        return $existing === '' ? $entry : $existing . "\n" . $entry;
    }

    private function invalidStatus(string $message): never
    {
        throw ValidationException::withMessages(['status' => $message]);
    }
}
