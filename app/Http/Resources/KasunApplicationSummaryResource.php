<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class KasunApplicationSummaryResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $nik = $this->beneficiary?->nik;

        return [
            'id' => $this->id,
            'ticket_number' => $this->ticket_number,
            'assistance_type' => $this->assistance_type?->value,
            'assistance_type_label' => $this->assistance_type?->label(),
            'beneficiary_name' => $this->beneficiary?->name,
            'nik_masked' => is_string($nik) && $nik !== ''
                ? substr($nik, 0, 6) . '****'
                : null,
            'submitted_at' => $this->submitted_at?->toISOString(),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'status_note' => $this->status_note,
        ];
    }
}
