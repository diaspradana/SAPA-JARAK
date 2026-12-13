<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class DocumentRequirementResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type?->value,
            'document_type' => $this->doc_type,
            'label' => $this->label,
            'is_required' => $this->is_required,
            'alternative_group' => $this->alternative_group,
            'max_files' => $this->max_files,
            'is_active' => $this->is_active,
        ];
    }
}
