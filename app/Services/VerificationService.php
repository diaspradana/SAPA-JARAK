<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Enums\Recommendation;
use App\Models\Application;
use App\Models\AuditLog;
use App\Models\Beneficiary;
use App\Models\Document;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Throwable;

class VerificationService
{
    private const ACTIVE_APPLICATION_STATUSES = [
        'SUBMITTED',
        'SURVEYED',
        'NEEDS_COMPLETION',
        'VERIFIED',
    ];

    public function __construct(
        private ApplicationService $applications,
        private DocumentService $documents,
        private WhatsAppNotificationService $whatsapp
    ) {
    }

    /**
     * @param array<string, mixed> $data
     * @param list<UploadedFile> $photos
     */
    public function submitKasunSurvey(
        Application $application,
        User $kasun,
        array $data,
        array $photos
    ): Application {
        $storedDocuments = [];

        try {
            $application = DB::transaction(function () use (
                $application,
                $kasun,
                $data,
                $photos,
                &$storedDocuments
            ): Application {
                $application = Application::query()
                    ->lockForUpdate()
                    ->findOrFail($application->id);

                if ($application->status !== ApplicationStatus::SUBMITTED) {
                    throw ValidationException::withMessages([
                        'status' => 'Survei hanya dapat dilakukan pada pengajuan berstatus Diajukan.',
                    ]);
                }

                $recommendation = Recommendation::from($data['recommendation']);
                $notes = trim((string) ($data['notes'] ?? ''));
                $distance = $this->distanceFromApplication($application, $data);
                if ($distance !== null && $distance > 500) {
                    $warning = sprintf(
                        'Peringatan: lokasi survei berjarak sekitar %d meter dari lokasi pengajuan.',
                        (int) round($distance)
                    );
                    $notes = $notes === '' ? $warning : $notes . "\n" . $warning;
                }

                $verification = $application->verifications()->create([
                    'verifier_id' => $kasun->id,
                    'surveyed_at' => now(),
                    'latitude' => $data['latitude'] ?? null,
                    'longitude' => $data['longitude'] ?? null,
                    'answers' => $data['answers'] ?? [],
                    'notes' => $notes === '' ? null : $notes,
                    'recommendation' => $recommendation,
                ]);

                foreach ($photos as $photo) {
                    $document = $this->documents->store(
                        $photo,
                        $application,
                        'FOTO_SURVEI',
                        $kasun
                    );
                    $document->description = 'verification_id:' . $verification->id;
                    $document->save();
                    $storedDocuments[] = $document;

                    if (!str_starts_with((string) $document->mime_type, 'image/')) {
                        throw ValidationException::withMessages([
                            'photos' => 'Lampiran survei harus berupa foto JPG atau PNG.',
                        ]);
                    }
                }

                $newStatus = $recommendation === Recommendation::PERLU_DILENGKAPI
                    ? ApplicationStatus::NEEDS_COMPLETION
                    : ApplicationStatus::SURVEYED;

                if ($recommendation === Recommendation::PERLU_DILENGKAPI) {
                    $application->status_note = $this->appendNote(
                        $application->status_note,
                        trim((string) $data['status_note'])
                    );
                    $application->save();
                }

                $this->applications->transition(
                    $application,
                    $newStatus,
                    $kasun->name,
                    [
                        'actor_user_id' => $kasun->id,
                        'recommendation' => $recommendation->value,
                        'photo_count' => count($photos),
                    ]
                );

                return $application->refresh();
            });
        } catch (Throwable $exception) {
            $this->cleanupStoredDocuments($storedDocuments);
            throw $exception;
        }

        if ($application->status === ApplicationStatus::NEEDS_COMPLETION) {
            $this->notifyApplicationReturned($application);
        }

        return $application;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, array<int, UploadedFile>> $uploadedDocuments
     */
    public function completeApplicationData(
        Application $application,
        User $kasun,
        array $data,
        array $uploadedDocuments
    ): Application {
        $storedDocuments = [];

        try {
            $application = DB::transaction(function () use (
                $application,
                $kasun,
                $data,
                $uploadedDocuments,
                &$storedDocuments
            ): Application {
                $application = Application::query()
                    ->lockForUpdate()
                    ->findOrFail($application->id);

                if ($application->status !== ApplicationStatus::NEEDS_COMPLETION) {
                    throw ValidationException::withMessages([
                        'status' => 'Data hanya dapat dilengkapi pada pengajuan berstatus Perlu Dilengkapi.',
                    ]);
                }

                $beneficiary = Beneficiary::query()
                    ->lockForUpdate()
                    ->findOrFail($application->beneficiary_id);
                $updatedFields = [];

                foreach ([
                    'nik' => 'nik',
                    'kk_number' => 'kk_number',
                    'phone' => 'phone',
                ] as $input => $field) {
                    $value = $data[$input] ?? null;
                    if ($this->isEmpty($beneficiary->{$field}) && is_string($value) && trim($value) !== '') {
                        if ($field === 'nik') {
                            $this->ensureNikIsAvailable(
                                trim($value),
                                $beneficiary,
                                (string) $application->getRawOriginal('assistance_type')
                            );
                        }

                        $beneficiary->{$field} = trim($value);
                        $updatedFields[] = $field;
                    }
                }

                if ($updatedFields !== []) {
                    $beneficiary->save();
                }

                foreach ($uploadedDocuments as $documentType => $files) {
                    foreach ($files as $file) {
                        $storedDocuments[] = $this->documents->store(
                            $file,
                            $application,
                            (string) $documentType,
                            $kasun
                        );
                    }
                }

                $this->applications->transition(
                    $application,
                    ApplicationStatus::SUBMITTED,
                    $kasun->name,
                    [
                        'actor_user_id' => $kasun->id,
                        'completed_fields' => $updatedFields,
                        'uploaded_document_count' => count($storedDocuments),
                    ]
                );

                return $application->refresh();
            });
        } catch (Throwable $exception) {
            $this->cleanupStoredDocuments($storedDocuments);
            throw $exception;
        }

        $this->notifyApplicationReceived($application);

        return $application;
    }

    /**
     * @param array<string, mixed> $coordinates
     */
    private function distanceFromApplication(Application $application, array $coordinates): ?float
    {
        if (
            $application->latitude === null
            || $application->longitude === null
            || !isset($coordinates['latitude'], $coordinates['longitude'])
        ) {
            return null;
        }

        $earthRadius = 6371000;
        $lat1 = deg2rad((float) $application->latitude);
        $lat2 = deg2rad((float) $coordinates['latitude']);
        $latDelta = deg2rad($lat2 - $lat1);
        $lonDelta = deg2rad((float) $coordinates['longitude'] - (float) $application->longitude);
        $a = sin($latDelta / 2) ** 2
            + cos($lat1) * cos($lat2) * sin($lonDelta / 2) ** 2;

        return $earthRadius * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    private function appendNote(?string $existing, string $next): string
    {
        $existing = trim((string) $existing);

        return $existing === '' ? $next : $existing . "\n" . $next;
    }

    private function isEmpty(?string $value): bool
    {
        return $value === null || trim($value) === '';
    }

    private function ensureNikIsAvailable(
        string $nik,
        Beneficiary $beneficiary,
        string $assistanceType
    ): void {
        $otherBeneficiaryIds = Beneficiary::query()
            ->where('nik', $nik)
            ->whereKeyNot($beneficiary->id)
            ->lockForUpdate()
            ->pluck('id');

        if ($otherBeneficiaryIds->isEmpty()) {
            return;
        }

        $hasActiveApplication = Application::query()
            ->whereIn('beneficiary_id', $otherBeneficiaryIds)
            ->where('assistance_type', $assistanceType)
            ->whereIn('status', self::ACTIVE_APPLICATION_STATUSES)
            ->exists();

        if ($hasActiveApplication) {
            throw ValidationException::withMessages([
                'nik' => 'Data identitas tidak dapat digunakan untuk melengkapi pengajuan ini.',
            ]);
        }
    }

    /**
     * @param list<Document> $documents
     */
    private function cleanupStoredDocuments(array $documents): void
    {
        foreach ($documents as $document) {
            try {
                $this->documents->delete($document);
            } catch (Throwable $exception) {
                Log::critical('Gagal membersihkan berkas privat setelah transaksi Kasun dibatalkan.', [
                    'document_id' => $document->id,
                    'exception_class' => $exception::class,
                ]);
            }
        }
    }

    private function notifyApplicationReturned(Application $application): void
    {
        try {
            $this->whatsapp->notifyApplicationReturned($application);
        } catch (Throwable $exception) {
            Log::warning('Kasun menyimpan perubahan, tetapi notifikasi WhatsApp gagal.', [
                'application_id' => $application->id,
                'exception_class' => $exception::class,
            ]);
        }
    }

    private function notifyApplicationReceived(Application $application): void
    {
        try {
            $this->whatsapp->notifyApplicationReceived($application);
        } catch (Throwable $exception) {
            Log::warning('Data Kasun tersimpan, tetapi notifikasi WhatsApp gagal.', [
                'application_id' => $application->id,
                'exception_class' => $exception::class,
            ]);
        }
    }
}
