<?php

namespace App\Http\Requests\Api;

use App\Models\Application;
use App\Models\DocumentRequirement;
use App\Models\User;
use App\Policies\ApplicationPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class CompleteApplicationDataRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $application = Application::query()->find($this->route('id'));

        return $application === null
            || ($user instanceof User && app(ApplicationPolicy::class)->accessKasun($user, $application));
    }

    public function rules(): array
    {
        return [
            'nik' => ['sometimes', 'nullable', 'digits:16'],
            'kk_number' => ['sometimes', 'nullable', 'digits:16'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
            'documents' => ['sometimes', 'array'],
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

            $application = Application::query()->find($this->route('id'));
            if (!$application) {
                return;
            }

            $requirements = DocumentRequirement::active()
                ->forType((string) $application->getRawOriginal('assistance_type'))
                ->get()
                ->keyBy('doc_type');
            $uploads = $this->file('documents', []);
            $hasAnyField = collect(['nik', 'kk_number', 'phone'])
                ->contains(fn (string $field) => $this->filled($field));

            if ($uploads === [] && !$hasAnyField) {
                $validator->errors()->add(
                    'completion',
                    'Isi minimal satu data penerima atau unggah dokumen tambahan.'
                );
                return;
            }

            foreach ($uploads as $documentType => $files) {
                $requirement = $requirements->get((string) $documentType);
                if (!$requirement) {
                    $validator->errors()->add(
                        "documents.{$documentType}",
                        'Jenis dokumen tidak aktif atau tidak sesuai dengan jenis bantuan.'
                    );
                    continue;
                }

                $maxFiles = $requirement->max_files;
                if ($maxFiles !== null) {
                    $existingCount = $application->documents()
                        ->where('document_type', $documentType)
                        ->count();
                    if ($existingCount + count($files) > $maxFiles) {
                        $validator->errors()->add(
                            "documents.{$documentType}",
                            "{$requirement->label}: maksimal {$maxFiles} berkas."
                        );
                    }
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'nik.digits' => 'NIK harus terdiri dari 16 angka.',
            'kk_number.digits' => 'Nomor KK harus terdiri dari 16 angka.',
            'documents.*.*.file' => 'Lampiran harus berupa berkas yang valid.',
            'documents.*.*.max' => 'Ukuran setiap berkas maksimal 10 MB.',
        ];
    }
}
