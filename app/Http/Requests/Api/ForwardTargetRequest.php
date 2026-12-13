<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ForwardTargetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'name' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'serves_type' => [
                $creating ? 'required' : 'sometimes',
                Rule::in(['RTLH', 'DISABILITAS', 'BOTH']),
            ],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama dinas tujuan wajib diisi.',
            'serves_type.required' => 'Jenis bantuan yang dilayani wajib dipilih.',
            'serves_type.in' => 'Jenis bantuan yang dilayani tidak valid.',
            'email.email' => 'Format email dinas tujuan tidak valid.',
        ];
    }
}
