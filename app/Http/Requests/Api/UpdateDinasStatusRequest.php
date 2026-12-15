<?php

namespace App\Http\Requests\Api;

use App\Enums\DinasStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateDinasStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'forwarding_id' => ['required', 'integer', Rule::exists('application_forwardings', 'id')],
            'dinas_status' => ['required', Rule::enum(DinasStatus::class)],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'forwarding_id.required' => 'Riwayat penerusan wajib dipilih.',
            'forwarding_id.exists' => 'Riwayat penerusan tidak ditemukan.',
            'dinas_status.required' => 'Status dari dinas wajib dipilih.',
            'dinas_status.enum' => 'Status dari dinas tidak valid.',
            'note.max' => 'Catatan maksimal 500 karakter.',
        ];
    }
}
