<?php

namespace App\Http\Requests\Api;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StaffRegistrationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'phone' => is_string($this->input('phone')) ? trim($this->input('phone')) : $this->input('phone'),
            'email' => is_string($this->input('email')) && trim($this->input('email')) !== ''
                ? strtolower(trim($this->input('email')))
                : null,
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['required', 'string', 'max:30', 'unique:users,phone'],
            'email' => ['nullable', 'email', 'max:191', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
            'role' => ['required', Rule::in(['admin', 'kasun'])],
            'invitation_code' => ['sometimes', 'nullable', 'string', 'max:64'],
            'hamlet_id' => [
                Rule::requiredIf(fn (): bool => $this->input('role') === 'kasun'),
                'nullable',
                'integer',
                Rule::exists('hamlets', 'id')->where('status', 'active'),
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Nama wajib diisi.',
            'phone.required' => 'Nomor telepon wajib diisi.',
            'phone.unique' => 'Pendaftaran tidak dapat diproses dengan data tersebut.',
            'email.unique' => 'Pendaftaran tidak dapat diproses dengan data tersebut.',
            'password.min' => 'Kata sandi minimal 8 karakter.',
            'hamlet_id.required' => 'Dusun Kasun wajib dipilih.',
            'hamlet_id.exists' => 'Dusun tidak tersedia.',
        ];
    }
}
