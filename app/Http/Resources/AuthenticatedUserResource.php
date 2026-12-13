<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuthenticatedUserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'phone_verified' => $this->phone_verified_at !== null,
            'role' => $this->role,
            'status' => $this->status,
            'nik' => $this->nik,
            'kk_number' => $this->kk_number,
            'hamlet' => $this->hamlet
                ? [
                    'id' => $this->hamlet->id,
                    'name' => $this->hamlet->name,
                    'code' => $this->hamlet->code,
                ]
                : null,
            'rt' => $this->rt,
            'rw' => $this->rw,
            'address' => $this->address,
        ];
    }
}
