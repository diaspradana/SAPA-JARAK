<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class KasunApplicationDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'ticket_number' => $this->ticket_number,
            'assistance_type' => $this->assistance_type?->value,
            'assistance_type_label' => $this->assistance_type?->label(),
            'status' => $this->status?->value,
            'status_label' => $this->status?->label(),
            'status_note' => $this->status_note,
            'submitted_at' => $this->submitted_at?->toISOString(),
            'description' => $this->description,
            'needs_description' => $this->needs_description,
            'assistance_details' => $this->assistance_details,
            'is_on_behalf' => $this->is_on_behalf,
            'application_location' => [
                'latitude' => $this->latitude,
                'longitude' => $this->longitude,
            ],
            'reporter' => [
                'name' => $this->reporter_name,
                'phone' => $this->reporter_phone,
                'relationship' => $this->reporter_relationship,
            ],
            'beneficiary' => [
                'name' => $this->beneficiary?->name,
                'nik' => $this->beneficiary?->nik,
                'kk_number' => $this->beneficiary?->kk_number,
                'phone' => $this->beneficiary?->phone,
                'address' => $this->beneficiary?->address,
                'rt' => $this->beneficiary?->rt,
                'rw' => $this->beneficiary?->rw,
            ],
            'hamlet' => [
                'id' => $this->hamlet?->id,
                'name' => $this->hamlet?->name,
            ],
            'documents' => $this->documents
                ->map(fn ($document) => [
                    'id' => $document->id,
                    'document_type' => $document->document_type,
                    'original_filename' => $document->original_filename,
                    'file_size' => $document->file_size,
                    'mime_type' => $document->mime_type,
                    'uploaded_at' => $document->created_at?->toISOString(),
                ])
                ->values(),
            'surveys' => $this->verifications
                ->map(fn ($verification) => [
                    'id' => $verification->id,
                    'verifier_name' => $verification->verifier?->name,
                    'surveyed_at' => $verification->surveyed_at?->toISOString(),
                    'latitude' => $verification->latitude,
                    'longitude' => $verification->longitude,
                    'answers' => $verification->answers,
                    'notes' => $verification->notes,
                    'recommendation' => $verification->recommendation?->value,
                    'recommendation_label' => $verification->recommendation?->label(),
                ])
                ->values(),
        ];
    }
}
