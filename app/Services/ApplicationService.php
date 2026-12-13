<?php

namespace App\Services;

use App\Enums\ApplicationStatus;
use App\Exceptions\InvalidApplicationStatusTransitionException;
use App\Models\Application;
use App\Models\Beneficiary;
use App\Models\Hamlet;
use App\Models\Notification;
use App\Models\AuditLog;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ApplicationService
{
    private const VALID_TRANSITIONS = [
        'SUBMITTED' => ['SURVEYED', 'NEEDS_COMPLETION'],
        'SURVEYED' => ['VERIFIED', 'NEEDS_COMPLETION', 'REJECTED'],
        'NEEDS_COMPLETION' => ['SUBMITTED', 'REJECTED'],
        'VERIFIED' => ['FORWARDED'],
        'FORWARDED' => [],
        'REJECTED' => [],
    ];

    public function generateTicketNumber(): string
    {
        $year = now()->format('Y');
        $prefix = "SPJ-{$year}-";
        $lastSequence = 0;

        $tickets = Application::withTrashed()
            ->where('ticket_number', 'like', $prefix . '%')
            ->pluck('ticket_number');

        foreach ($tickets as $ticket) {
            if (preg_match('/^' . preg_quote($prefix, '/') . '(\d{4})$/', $ticket, $matches)) {
                $lastSequence = max($lastSequence, (int) $matches[1]);
            }
        }

        if ($lastSequence >= 9999) {
            throw new RuntimeException("Nomor tiket untuk tahun {$year} telah mencapai batas.");
        }

        return $prefix . str_pad((string) ($lastSequence + 1), 4, '0', STR_PAD_LEFT);
    }

    /**
     * Create application with beneficiary.
     */
    public function createApplication(array $data): Application
    {
        return DB::transaction(function () use ($data): Application {
            $hamlet = Hamlet::whereKey($data['hamlet_id'])
                ->lockForUpdate()
                ->firstOrFail();

            $beneficiary = isset($data['beneficiary_id'])
                ? Beneficiary::whereKey($data['beneficiary_id'])->lockForUpdate()->firstOrFail()
                : Beneficiary::create([
                    'name' => $data['beneficiary_name'],
                    'nik' => $data['nik'] ?? null,
                    'kk_number' => $data['kk_number'] ?? null,
                    'phone' => $data['beneficiary_phone'] ?? null,
                    'hamlet_id' => $hamlet->id,
                    'rt' => $data['rt'] ?? '01',
                    'rw' => $data['rw'] ?? '01',
                    'address' => $data['address'] ?? 'Desa Jarak',
                    'is_unregistered' => !empty($data['is_unregistered']),
                    'dtks_status' => $data['dtks_status'] ?? 'Belum Terdaftar',
                ]);

            $ticket = $this->generateTicketNumber();
            $application = Application::create([
                'ticket_number' => $ticket,
                'beneficiary_id' => $beneficiary->id,
                'hamlet_id' => $hamlet->id,
                'reporter_name' => $data['reporter_name'] ?? $beneficiary->name,
                'reporter_phone' => $data['reporter_phone'] ?? $beneficiary->phone,
                'reporter_relationship' => $data['reporter_relationship'] ?? 'Diri Sendiri',
                'assistance_type' => $data['assistance_type'],
                'status' => ApplicationStatus::SUBMITTED,
                'is_on_behalf' => $data['is_on_behalf'] ?? false,
                'status_note' => $data['status_note'] ?? null,
                'description' => $data['description'] ?? null,
                'needs_description' => $data['needs_description'] ?? null,
                'assistance_details' => $data['assistance_details'] ?? null,
                'latitude' => $data['latitude'] ?? null,
                'longitude' => $data['longitude'] ?? null,
                'submitted_at' => now(),
            ]);

            AuditLog::create([
                'application_id' => $application->id,
                'actor_name' => $application->reporter_name,
                'action' => 'SUBMITTED',
                'entity_type' => Application::class,
                'entity_id' => $application->id,
                'new_values' => [
                    'ticket_number' => $ticket,
                    'assistance_type' => $application->assistance_type?->value,
                    'status' => ApplicationStatus::SUBMITTED->value,
                ],
                'ip_address' => request()->ip(),
                'user_agent' => request()->userAgent(),
            ]);

            return $application;
        });
    }

    /**
     * Transition application status according to the revised workflow.
     *
     * @throws InvalidApplicationStatusTransitionException
     */
    public function transition(
        Application $application,
        ApplicationStatus $newStatus,
        ?string $actor = null,
        ?array $meta = [],
    ): Application {
        $oldStatus = $application->status;
        if (
            !$oldStatus instanceof ApplicationStatus
            || !in_array($newStatus->value, self::VALID_TRANSITIONS[$oldStatus->value], true)
        ) {
            $rawStatus = $application->getRawOriginal('status')
                ?? $application->getAttributes()['status']
                ?? 'UNKNOWN';

            throw new InvalidApplicationStatusTransitionException((string) $rawStatus, $newStatus->value);
        }

        $changedAt = now();
        $application->status = $newStatus;
        if ($newStatus === ApplicationStatus::VERIFIED) {
            $application->verified_at = $changedAt;
        }
        $application->save();

        AuditLog::create([
            'application_id' => $application->id,
            'user_id' => $meta['actor_user_id'] ?? null,
            'actor_name' => $actor ?? 'System',
            'action' => 'STATUS_CHANGED',
            'entity_type' => Application::class,
            'entity_id' => $application->id,
            'old_values' => ['status' => $oldStatus->value],
            'new_values' => [
                'status' => $newStatus->value,
                'changed_at' => $changedAt->toISOString(),
                'meta' => $meta,
            ],
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
        ]);

        return $application;
    }

    public function canForwardAgain(Application $application): bool
    {
        return $application->status === ApplicationStatus::FORWARDED;
    }

}
