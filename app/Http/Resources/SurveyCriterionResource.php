<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SurveyCriterionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type?->value,
            'label' => $this->label,
            'input_type' => $this->input_type?->value,
            'options' => $this->options,
            'sort_order' => $this->sort_order,
            'is_active' => $this->is_active,
        ];
    }
}
