<?php

namespace App\Http\Resources;

use App\Enums\ApplicationStatus;
use App\Models\SurveyCriterion;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DesaApplicationDetailResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $criterionIds = $this->verifications
            ->flatMap(fn ($verification) => array_keys($verification->answers ?? []))
            ->unique()
            ->map(fn ($id) => (int) $id)
            ->values();
        $criteria = SurveyCriterion::query()
            ->whereIn('id', $criterionIds)
            ->get()
            ->keyBy('id');
        $documents = $this->documents;
        $legacyPhotoAssignments = [];

        foreach ($documents->where('document_type', 'FOTO_SURVEI')->whereNull('description') as $document) {
            if ($document->created_at === null) {
                continue;
            }

            $nearestVerification = $this->verifications
                ->filter(fn ($verification) => $verification->surveyed_at !== null)
                ->sortBy(fn ($verification) =>
                    abs($verification->surveyed_at->getTimestamp() - $document->created_at->getTimestamp())
                )
                ->first();

            if ($nearestVerification !== null) {
                $legacyPhotoAssignments[$document->id] = $nearestVerification->id;
            }
        }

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
            'documents' => $documents
                ->map(fn ($document) => $this->documentMetadata($document))
                ->values(),
            'surveys' => $this->verifications
                ->sortByDesc('id')
                ->values()
                ->map(function ($verification) use ($criteria, $documents, $legacyPhotoAssignments): array {
                    $answers = [];
                    foreach ($verification->answers ?? [] as $criterionId => $value) {
                        $criterion = $criteria->get((int) $criterionId);
                        $answers[] = [
                            'criterion_id' => (int) $criterionId,
                            'label' => $criterion?->label ?? 'Kriteria tidak tersedia',
                            'input_type' => $criterion?->input_type?->value,
                            'value' => $value,
                        ];
                    }

                    $marker = 'verification_id:' . $verification->id;
                    $photos = $documents
                        ->filter(fn ($document) =>
                            $document->document_type === 'FOTO_SURVEI'
                            && (
                                $document->description === $marker
                                || ($document->description === null
                                    && ($legacyPhotoAssignments[$document->id] ?? null) === $verification->id)
                            )
                        )
                        ->map(fn ($document) => $this->documentMetadata($document))
                        ->values();

                    return [
                        'id' => $verification->id,
                        'verifier_name' => $verification->verifier?->name,
                        'surveyed_at' => $verification->surveyed_at?->toISOString(),
                        'recommendation' => $verification->recommendation?->value,
                        'recommendation_label' => $verification->recommendation?->label(),
                        'answers' => $answers,
                        'notes' => $verification->notes,
                        'latitude' => $verification->latitude,
                        'longitude' => $verification->longitude,
                        'photos' => $photos,
                    ];
                }),
            'status_history' => $this->auditLogs
                ->filter(fn ($log) => in_array($log->action, ['SUBMITTED', 'STATUS_CHANGED'], true))
                ->sortBy('created_at')
                ->map(function ($log): ?array {
                    $status = $log->new_values['status'] ?? null;
                    if (!is_string($status)) {
                        return null;
                    }

                    return [
                        'status' => $status,
                        'label' => ApplicationStatus::tryFrom($status)?->label(),
                        'date' => $log->created_at?->toISOString(),
                        'actor' => $log->actor_name,
                        'decision' => $log->new_values['meta']['decision'] ?? null,
                    ];
                })
                ->filter()
                ->values(),
            'forwardings' => $this->forwardings
                ->sortByDesc('sent_at')
                ->values()
                ->map(fn ($forwarding) => [
                    'id' => $forwarding->id,
                    'forwarded_to_name' => $forwarding->forwarded_to_name,
                    'letter_number' => $forwarding->letter_number,
                    'sent_via' => $forwarding->sent_via?->value,
                    'sent_at' => $forwarding->sent_at?->toISOString(),
                    'sender_name' => $forwarding->sender?->name,
                    'email_status' => $forwarding->email_status,
                    'dinas_status' => $forwarding->dinas_status?->value,
                    'dinas_status_note' => $forwarding->dinas_status_note,
                ]),
        ];
    }

    private function documentMetadata(object $document): array
    {
        return [
            'id' => $document->id,
            'document_type' => $document->document_type,
            'file_size' => $document->file_size,
            'mime_type' => $document->mime_type,
            'uploaded_at' => $document->created_at?->toISOString(),
        ];
    }
}
