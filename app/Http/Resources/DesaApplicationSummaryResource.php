<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DesaApplicationSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $nik = $this->beneficiary?->nik;

        return [
            'id' => $this->id,
            'ticket_number' => $this->ticket_number,
            'assistance_type' => $this->assistance_type?->value,
            'assistance_type_label' => $this->assistance_type?->label(),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'submitted_at' => $this->submitted_at?->toISOString(),
            'status_note' => $this->status_note,
            'beneficiary_name' => $this->beneficiary?->name,
            'nik_masked' => is_string($nik) && $nik !== ''
                ? substr($nik, 0, 6) . '****'
                : null,
            'hamlet' => [
                'id' => $this->hamlet?->id,
                'name' => $this->hamlet?->name,
            ],
            'latest_recommendation' => $this->latestVerification?->recommendation?->value,
        ];
    }
}
