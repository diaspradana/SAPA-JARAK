<?php

namespace App\Http\Requests\Api;

use App\Models\DocumentRequirement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class DocumentRequirementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $creating = $this->isMethod('post');

        return [
            'type' => [$creating ? 'required' : 'sometimes', Rule::in(['RTLH', 'DISABILITAS'])],
            'document_type' => [$creating ? 'required' : 'sometimes', 'string', 'max:100'],
            'label' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'is_required' => [$creating ? 'required' : 'sometimes', 'boolean'],
            'alternative_group' => ['sometimes', 'nullable', 'string', 'max:100'],
            'max_files' => [$creating ? 'required' : 'sometimes', 'integer', 'between:1,10'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $type = $this->input('type');
            $documentType = $this->input('document_type');
            if ($type === null || $documentType === null || $validator->errors()->isNotEmpty()) {
                return;
            }

            $query = DocumentRequirement::query()
                ->where('type', $type)
                ->where('doc_type', $documentType);
            if ($this->route('id') !== null) {
                $query->whereKeyNot($this->route('id'));
            }

            if ($query->exists()) {
                $validator->errors()->add(
                    'document_type',
                    'Tipe dokumen tersebut sudah digunakan untuk jenis bantuan ini.'
                );
            }
        });
    }

    public function messages(): array
    {
        return [
            'type.required' => 'Jenis bantuan wajib dipilih.',
            'type.in' => 'Jenis bantuan tidak valid.',
            'document_type.required' => 'Tipe dokumen wajib diisi.',
            'label.required' => 'Label dokumen wajib diisi.',
            'is_required.required' => 'Status wajib atau opsional harus dipilih.',
            'max_files.required' => 'Batas jumlah berkas wajib diisi.',
            'max_files.between' => 'Batas jumlah berkas harus antara 1 dan 10.',
        ];
    }
}
