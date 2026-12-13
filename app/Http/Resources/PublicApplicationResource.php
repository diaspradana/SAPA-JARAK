<?php

namespace App\Http\Resources;

use App\Enums\ApplicationStatus;
use App\Enums\AssistanceType;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PublicApplicationResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $status = $this->getRawOriginal('status');
        $assistanceType = $this->getRawOriginal('assistance_type');
        $statusEnum = is_string($status) ? ApplicationStatus::tryFrom($status) : null;
        $assistanceEnum = is_string($assistanceType) ? AssistanceType::tryFrom($assistanceType) : null;
        $forwarding = $statusEnum === ApplicationStatus::FORWARDED && $this->relationLoaded('forwardings')
            ? $this->forwardings->first()
            : null;

        return [
            'ticket_number' => $this->ticket_number,
            'assistance_type' => $assistanceType,
            'assistance_type_label' => $assistanceEnum?->label(),
            'submitted_at' => $this->submitted_at?->toISOString(),
            'status' => $status,
            'status_label' => $statusEnum?->label(),
            'status_history' => $this->statusHistory(),
            'forwarded_to_name' => $forwarding?->forwarded_to_name,
            'forwarded_at' => $forwarding?->sent_at?->toISOString(),
        ];
    }

    /**
     * @return list<array{status: string, label: ?string, tanggal: ?string}>
     */
    private function statusHistory(): array
    {
        if (!$this->relationLoaded('auditLogs')) {
            return [];
        }

        return $this->auditLogs
            ->sortBy('created_at')
            ->filter(fn ($log) => in_array($log->action, ['SUBMITTED', 'STATUS_CHANGED'], true))
            ->map(function ($log): ?array {
                $status = $log->new_values['status'] ?? null;
                if (!is_string($status)) {
                    return null;
                }

                return [
                    'status' => $status,
                    'label' => ApplicationStatus::tryFrom($status)?->label(),
                    'tanggal' => $log->created_at?->toISOString(),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }
}
