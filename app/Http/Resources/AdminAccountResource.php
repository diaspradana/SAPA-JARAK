<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminAccountResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'role' => $this->role,
            'status' => $this->status,
            'hamlet_id' => $this->hamlet_id,
            'nik' => $this->nik,
            'kk_number' => $this->kk_number,
            'rt' => $this->rt,
            'rw' => $this->rw,
            'address' => $this->address,
            'created_at' => $this->created_at?->toISOString(),
            'hamlet' => $this->whenLoaded('hamlet', fn () => $this->hamlet
                ? [
                    'id' => $this->hamlet->id,
                    'name' => $this->hamlet->name,
                    'code' => $this->hamlet->code,
                ]
                : null),
            'verifications_count' => $this->when(
                array_key_exists('verifications_count', $this->resource->getAttributes()),
                $this->verifications_count
            ),
            'audit_logs_count' => $this->when(
                array_key_exists('audit_logs_count', $this->resource->getAttributes()),
                $this->audit_logs_count
            ),
        ];
    }
}
