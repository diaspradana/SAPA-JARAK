<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuditLogResource extends JsonResource
{
    private const SAFE_VALUE_KEYS = [
        'status',
        'old_status',
        'new_status',
        'changed_at',
        'decision',
        'recommendation',
        'photo_count',
        'uploaded_document_count',
        'completed_fields',
        'forwarding_id',
        'letter_number',
        'sent_via',
        'email_status',
        'dinas_status',
        'document_id',
        'document_type',
        'preview',
        'images_skipped',
        'row_count',
        'outcome',
        'requested_role',
        'changed_keys',
        'filters',
        'role',
        'hamlet_id',
    ];

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'application_id' => $this->application_id,
            'user_id' => $this->user_id,
            'actor_name' => $this->actor_name,
            'action' => $this->action,
            'entity_type' => $this->entity_type,
            'entity_id' => $this->entity_id,
            'old_values' => $this->safeValues($this->old_values),
            'new_values' => $this->safeValues($this->new_values),
            'ip_address' => $this->ip_address,
            'created_at' => $this->created_at?->toISOString(),
            'user' => $this->whenLoaded('user', fn () => $this->user
                ? [
                    'id' => $this->user->id,
                    'name' => $this->user->name,
                    'role' => $this->user->role,
                ]
                : null),
            'application' => $this->whenLoaded('application', fn () => $this->application
                ? [
                    'id' => $this->application->id,
                    'ticket_number' => $this->application->ticket_number,
                    'status' => $this->application->status?->value ?? $this->application->status,
                    'assistance_type' => $this->application->assistance_type?->value
                        ?? $this->application->assistance_type,
                ]
                : null),
        ];
    }

    private function safeValues(?array $values): array
    {
        if ($values === null) {
            return [];
        }

        $safe = [];
        foreach (self::SAFE_VALUE_KEYS as $key) {
            if (array_key_exists($key, $values)) {
                $safe[$key] = $key === 'filters' && is_array($values[$key])
                    ? array_intersect_key($values[$key], array_flip([
                        'status',
                        'type',
                        'assistance_type',
                        'hamlet_id',
                        'date_from',
                        'date_to',
                        'format',
                        'year',
                    ]))
                    : $values[$key];
            }
        }

        if (is_array($values['meta'] ?? null)) {
            $safe['meta'] = $this->safeValues($values['meta']);
        }

        return $safe;
    }
}
