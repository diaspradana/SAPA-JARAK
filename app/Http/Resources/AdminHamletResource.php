<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AdminHamletResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'code' => $this->code,
            'head_name' => $this->head_name,
            'head_phone' => $this->head_phone,
            'status' => $this->status,
            'applications_count' => $this->when(
                array_key_exists('applications_count', $this->resource->getAttributes()),
                $this->applications_count
            ),
            'beneficiaries_count' => $this->when(
                array_key_exists('beneficiaries_count', $this->resource->getAttributes()),
                $this->beneficiaries_count
            ),
            'users_count' => $this->when(
                array_key_exists('users_count', $this->resource->getAttributes()),
                $this->users_count
            ),
            'users' => $this->whenLoaded('users', fn () =>
                $this->users->map(fn ($user) => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'role' => $user->role,
                    'phone' => $user->phone,
                    'email' => $user->email,
                    'status' => $user->status,
                ])->values()
            ),
        ];
    }
}
