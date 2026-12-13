<?php

namespace App\Http\Requests\Api;

use App\Models\Application;
use App\Models\ForwardTarget;
use App\Enums\ForwardTargetType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ForwardApplicationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'forward_target_id' => [
                'required_without:forwarded_to_name',
                'nullable',
                'integer',
                Rule::exists('forward_targets', 'id'),
            ],
            'forwarded_to_name' => [
                'required_without:forward_target_id',
                'nullable',
                'string',
                'max:255',
            ],
            'letter_number' => ['sometimes', 'nullable', 'string', 'max:255'],
            'send_email' => ['required', 'boolean'],
            'email_override' => ['sometimes', 'nullable', 'email', 'max:191'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if (
                $this->filled('forward_target_id')
                && $this->filled('forwarded_to_name')
            ) {
                $validator->errors()->add(
                    'forwarded_to_name',
                    'Pilih dinas dari data master atau masukkan nama dinas manual, bukan keduanya.'
                );
            }

            if ($this->filled('email_override') && !$this->boolean('send_email')) {
                $validator->errors()->add(
                    'email_override',
                    'Alamat email override hanya dapat dipakai bila pengiriman email diaktifkan.'
                );
            }

            $applicationId = $this->route('id');
            $targetId = $this->input('forward_target_id');
            if ($applicationId === null || $targetId === null) {
                return;
            }

            $application = Application::query()->find($applicationId);
            $target = ForwardTarget::query()->find($targetId);
            if (!$application || !$target) {
                return;
            }

            if (!$target->is_active) {
                $validator->errors()->add('forward_target_id', 'Dinas tujuan tidak aktif.');
            }

            if (
                $target->serves_type !== ForwardTargetType::BOTH
                && $target->serves_type?->value !== $application->assistance_type?->value
            ) {
                $validator->errors()->add(
                    'forward_target_id',
                    'Dinas tujuan tidak melayani jenis bantuan ini.'
                );
            }
        });
    }

    public function messages(): array
    {
        return [
            'forward_target_id.required_without' => 'Pilih dinas tujuan atau isi nama dinas manual.',
            'forward_target_id.exists' => 'Dinas tujuan tidak ditemukan.',
            'forwarded_to_name.required_without' => 'Nama dinas manual wajib diisi bila tidak memilih dinas master.',
            'send_email.required' => 'Pilihan pengiriman email wajib diisi.',
            'send_email.boolean' => 'Pilihan pengiriman email tidak valid.',
            'email_override.email' => 'Alamat email override tidak valid.',
            'letter_number.max' => 'Nomor surat maksimal 255 karakter.',
        ];
    }
}
