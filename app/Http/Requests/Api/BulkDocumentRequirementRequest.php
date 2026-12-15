<?php

namespace App\Http\Requests\Api;

use App\Models\DocumentRequirement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class BulkDocumentRequirementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'requirements' => ['required', 'array', 'min:1', 'max:20'],
            'requirements.*.id' => [
                'sometimes',
                'integer',
                'distinct',
                Rule::exists('document_requirements', 'id'),
            ],
            'requirements.*.type' => ['required', Rule::in(['RTLH', 'DISABILITAS'])],
            'requirements.*.document_type' => ['required', 'string', 'max:100'],
            'requirements.*.label' => ['required', 'string', 'max:255'],
            'requirements.*.is_required' => ['required', 'boolean'],
            'requirements.*.alternative_group' => ['nullable', 'string', 'max:100'],
            'requirements.*.max_files' => ['required', 'integer', 'between:1,10'],
            'requirements.*.is_active' => ['required', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $seen = [];
            $updatedIds = [];
            foreach ($this->input('requirements', []) as $index => $requirement) {
                if (isset($requirement['id'])) {
                    $updatedIds[] = (int) $requirement['id'];
                }

                $key = $requirement['type'] . ':' . $requirement['document_type'];
                if (isset($seen[$key])) {
                    $validator->errors()->add(
                        "requirements.{$index}.document_type",
                        'Tipe dokumen duplikat dalam permintaan bulk.'
                    );
                }
                $seen[$key] = true;
            }

            foreach ($this->input('requirements', []) as $index => $requirement) {
                $query = DocumentRequirement::query()
                    ->where('type', $requirement['type'])
                    ->where('doc_type', $requirement['document_type']);

                if ($updatedIds !== []) {
                    $query->whereNotIn('id', $updatedIds);
                }

                if ($query->exists()) {
                    $validator->errors()->add(
                        "requirements.{$index}.document_type",
                        'Tipe dokumen tersebut sudah digunakan untuk jenis bantuan ini.'
                    );
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'requirements.required' => 'Daftar persyaratan wajib diisi.',
            'requirements.min' => 'Minimal satu persyaratan harus dikirim.',
            'requirements.max' => 'Maksimal 20 persyaratan per permintaan bulk.',
            'requirements.*.type.required' => 'Jenis bantuan wajib diisi pada setiap persyaratan.',
            'requirements.*.document_type.required' => 'Tipe dokumen wajib diisi pada setiap persyaratan.',
            'requirements.*.max_files.between' => 'Batas jumlah berkas harus antara 1 dan 10.',
        ];
    }
}
