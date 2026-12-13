<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\Beneficiary;
use App\Models\Document;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class PublicApplicationService
{
    private const MAX_TICKET_ATTEMPTS = 5;

    public function __construct(
        private ApplicationService $applications,
        private DocumentService $documents,
        private OtpService $otp,
        private WhatsAppNotificationService $whatsapp
    ) {
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, array<int, UploadedFile>> $uploadedDocuments
     */
    public function submit(array $data, array $uploadedDocuments): Application
    {
        $otpId = $this->otp->reserve($data['reporter_phone'], $data['otp_code']);
        $testingBypass = $otpId === null && $this->otp->isTestingBypass($data['otp_code']);
        if ($otpId === null && !$testingBypass) {
            throw ValidationException::withMessages([
                'otp_code' => 'Kode OTP tidak valid atau sudah kedaluwarsa.',
            ]);
        }

        $application = null;
        for ($attempt = 1; $attempt <= self::MAX_TICKET_ATTEMPTS; $attempt++) {
            $storedDocuments = [];

            try {
                $application = DB::transaction(function () use (
                    $data,
                    $uploadedDocuments,
                    $otpId,
                    &$storedDocuments
                ): Application {
                    $beneficiary = $this->resolveBeneficiary($data);
                    $this->ensureNoActiveDuplicate($beneficiary, $data['assistance_type']);
                    $hamletDiffersFromBeneficiary = (int) $beneficiary->hamlet_id !== (int) $data['hamlet_id'];

                    $application = $this->applications->createApplication([
                        'beneficiary_id' => $beneficiary->id,
                        'hamlet_id' => $data['hamlet_id'],
                        'reporter_name' => $data['reporter_name'],
                        'reporter_phone' => $data['reporter_phone'],
                        'reporter_relationship' => $data['reporter_relationship'],
                        'assistance_type' => $data['assistance_type'],
                        'is_on_behalf' => $data['is_on_behalf'],
                        'status_note' => $hamletDiffersFromBeneficiary
                            ? 'Dusun berbeda dari data penerima terdaftar'
                            : null,
                        'description' => $data['description'],
                        'needs_description' => $data['needs_description'] ?? null,
                        'assistance_details' => $data['assistance_details'] ?? null,
                        'latitude' => $data['latitude'] ?? null,
                        'longitude' => $data['longitude'] ?? null,
                    ]);

                    foreach ($uploadedDocuments as $documentType => $files) {
                        foreach ($files as $file) {
                            $storedDocuments[] = $this->documents->store(
                                $file,
                                $application,
                                (string) $documentType
                            );
                        }
                    }

                    if ($otpId !== null) {
                        $this->otp->consume($otpId, $data['reporter_phone'], $data['otp_code']);
                    }

                    return $application;
                });

                break;
            } catch (QueryException $exception) {
                $this->cleanupStoredDocuments($storedDocuments);
                if (!$this->isTicketNumberConflict($exception) || $attempt === self::MAX_TICKET_ATTEMPTS) {
                    throw $exception;
                }
            } catch (Throwable $exception) {
                $this->cleanupStoredDocuments($storedDocuments);
                throw $exception;
            }
        }

        if (!$application) {
            throw new \RuntimeException('Pengajuan tidak berhasil dibuat setelah percobaan ulang nomor tiket.');
        }

        try {
            $notification = $this->whatsapp->notifyApplicationReceived($application);
            if ($notification->status === 'FAILED') {
                Log::warning('WhatsApp pengajuan diterima gagal dikirim.', [
                    'application_id' => $application->id,
                ]);
            }
        } catch (Throwable $exception) {
            Log::error('Pengajuan tersimpan, tetapi notifikasi WhatsApp gagal dibuat.', [
                'application_id' => $application->id,
                'exception' => $exception->getMessage(),
            ]);
        }

        return $application;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function resolveBeneficiary(array $data): Beneficiary
    {
        $nik = $data['nik'] ?? null;
        if (is_string($nik) && $nik !== '') {
            $existing = Beneficiary::query()
                ->where('nik', $nik)
                ->orderBy('id')
                ->lockForUpdate()
                ->first();

            if ($existing) {
                $updates = [];
                foreach ([
                    'name' => 'beneficiary_name',
                    'kk_number' => 'kk_number',
                    'rt' => 'rt',
                    'rw' => 'rw',
                    'address' => 'address',
                ] as $field => $input) {
                    $current = $existing->{$field};
                    $incoming = $data[$input] ?? null;
                    if (($current === null || trim((string) $current) === '') && $incoming !== null && $incoming !== '') {
                        $updates[$field] = $incoming;
                    }
                }

                if ($updates !== []) {
                    $existing->fill($updates)->save();
                }

                return $existing->refresh();
            }
        }

        return Beneficiary::create([
            'name' => $data['beneficiary_name'],
            'nik' => $nik,
            'kk_number' => $data['kk_number'] ?? null,
            'hamlet_id' => $data['hamlet_id'],
            'rt' => $data['rt'],
            'rw' => $data['rw'],
            'address' => $data['address'],
            'is_unregistered' => $nik === null || $nik === '',
        ]);
    }

    private function ensureNoActiveDuplicate(Beneficiary $beneficiary, string $assistanceType): void
    {
        $hasActiveApplication = Application::query()
            ->where('beneficiary_id', $beneficiary->id)
            ->where('assistance_type', $assistanceType)
            ->whereIn('status', [
                ApplicationStatus::SUBMITTED->value,
                ApplicationStatus::SURVEYED->value,
                ApplicationStatus::NEEDS_COMPLETION->value,
                ApplicationStatus::VERIFIED->value,
            ])
            ->exists();

        if ($hasActiveApplication) {
            throw ValidationException::withMessages([
                'application' => 'Sudah ada pengajuan aktif untuk penerima ini. Silakan hubungi petugas desa.',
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
                Log::critical('Gagal membersihkan berkas privat setelah transaksi pengajuan dibatalkan.', [
                    'document_id' => $document->id,
                    'file_path' => $document->file_path,
                    'exception' => $exception->getMessage(),
                ]);
            }
        }
    }

    private function isTicketNumberConflict(QueryException $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'ticket_number')
            && (str_contains($message, 'unique') || str_contains($message, 'duplicate'));
    }
}
