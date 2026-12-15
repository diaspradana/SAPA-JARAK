<?php

namespace App\Http\Requests\Api;

use App\Services\DocumentService;
use App\Models\DocumentRequirement;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SubmitPublicApplicationRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        foreach (['reporter_name', 'reporter_phone', 'reporter_relationship'] as $field) {
            if (is_string($this->input($field))) {
                $this->merge([$field => trim($this->input($field))]);
            }
        }

        $details = $this->input('assistance_details');
        if (is_string($details)) {
            $decoded = json_decode($details, true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                $this->merge(['assistance_details' => $decoded]);
            }
        }
    }

    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        $isOnBehalf = filter_var($this->input('is_on_behalf'), FILTER_VALIDATE_BOOLEAN);

        return [
            'assistance_type' => ['required', Rule::in(['RTLH', 'DISABILITAS'])],
            'reporter_name' => ['required', 'string', 'max:150'],
            'reporter_phone' => ['required', 'string', 'min:9', 'max:30'],
            'reporter_relationship' => ['required', 'string', 'max:50'],
            'is_on_behalf' => ['required', 'boolean'],
            'beneficiary_name' => ['required', 'string', 'max:255'],
            'nik' => [$isOnBehalf ? 'nullable' : 'required', 'nullable', 'digits:16'],
            'kk_number' => [$isOnBehalf ? 'nullable' : 'required', 'nullable', 'digits:16'],
            'address' => ['required', 'string', 'max:2000'],
            'rt' => ['required', 'string', 'max:5'],
            'rw' => ['required', 'string', 'max:5'],
            'hamlet_id' => [
                'required',
                'integer',
                Rule::exists('hamlets', 'id')->where('status', 'active'),
            ],
            'description' => ['required', 'string', 'max:5000'],
            'needs_description' => ['nullable', 'string', 'max:5000'],
            'assistance_details' => ['nullable', 'array'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'otp_code' => ['required', 'digits:6'],
            'documents' => ['nullable', 'array'],
            'documents.*' => ['array'],
            'documents.*.*' => ['file', 'max:10240'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $requirements = app(DocumentService::class)
                ->validateRequirements(
                    (string) $this->input('assistance_type'),
                    $this->uploadedCounts(),
                    $this->boolean('is_on_behalf')
                );

            foreach ($requirements as $requirement) {
                $validator->errors()->add('documents', $requirement);
            }

            $allowedTypes = DocumentRequirement::active()
                ->forType((string) $this->input('assistance_type'))
                ->pluck('doc_type')
                ->all();

            foreach (array_keys($this->input('documents', [])) as $documentType) {
                if (!in_array($documentType, $allowedTypes, true)) {
                    $validator->errors()->add(
                        "documents.{$documentType}",
                        'Jenis dokumen tidak sesuai dengan jenis bantuan.'
                    );
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'assistance_type.required' => 'Jenis bantuan wajib dipilih.',
            'reporter_name.required' => 'Nama pemohon wajib diisi.',
            'reporter_phone.required' => 'Nomor WhatsApp pemohon wajib diisi.',
            'reporter_relationship.required' => 'Hubungan pemohon dengan penerima wajib diisi.',
            'is_on_behalf.required' => 'Status pengajuan atas nama orang lain wajib diisi.',
            'beneficiary_name.required' => 'Nama penerima bantuan wajib diisi.',
            'nik.required' => 'NIK penerima wajib diisi.',
            'nik.digits' => 'NIK harus terdiri dari 16 angka.',
            'kk_number.required' => 'Nomor KK wajib diisi.',
            'kk_number.digits' => 'Nomor KK harus terdiri dari 16 angka.',
            'address.required' => 'Alamat penerima wajib diisi.',
            'hamlet_id.exists' => 'Dusun yang dipilih tidak ditemukan atau tidak aktif.',
            'description.required' => 'Deskripsi pengajuan wajib diisi.',
            'otp_code.required' => 'Kode OTP wajib diisi.',
            'otp_code.digits' => 'Kode OTP harus terdiri dari 6 angka.',
            'documents.*.*.file' => 'Lampiran harus berupa berkas yang valid.',
            'documents.*.*.max' => 'Ukuran setiap berkas maksimal 10 MB.',
        ];
    }

    /**
     * @return array<string, int>
     */
    private function uploadedCounts(): array
    {
        $counts = [];
        foreach ($this->file('documents', []) as $documentType => $files) {
            $counts[$documentType] = is_array($files) ? count($files) : 0;
        }

        return $counts;
    }
}
