<?php

namespace App\Http\Requests\Api;

use App\Enums\CriterionInputType;
use App\Models\Application;
use App\Models\SurveyCriterion;
use App\Models\User;
use App\Policies\ApplicationPolicy;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SubmitKasunSurveyRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $answers = $this->input('answers');
        if (!is_array($answers)) {
            return;
        }

        foreach ($answers as $criterionId => $value) {
            if ($value === '1') {
                $answers[$criterionId] = true;
            } elseif ($value === '0') {
                $answers[$criterionId] = false;
            }
        }

        $this->merge(['answers' => $answers]);
    }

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
            'answers' => ['nullable', 'array'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'latitude' => ['nullable', 'numeric', 'between:-11,6'],
            'longitude' => ['nullable', 'numeric', 'between:95,141'],
            'recommendation' => [
                'required',
                Rule::in(['LAYAK_DITERUSKAN', 'PERLU_DILENGKAPI', 'TIDAK_LAYAK']),
            ],
            'status_note' => [
                'required_if:recommendation,PERLU_DILENGKAPI',
                'nullable',
                'string',
                'max:5000',
            ],
            'photos' => ['nullable', 'array', 'max:5'],
            'photos.*' => ['required', 'image', 'mimes:jpg,jpeg,png', 'max:10240'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            if (
                $this->input('recommendation') === 'LAYAK_DITERUSKAN'
                && count($this->file('photos', [])) < 1
            ) {
                $validator->errors()->add(
                    'photos',
                    'Unggah minimal satu foto lapangan untuk rekomendasi layak diteruskan.'
                );
            }

            $application = Application::query()->find($this->route('id'));
            if (!$application) {
                return;
            }

            $type = $application->getRawOriginal('assistance_type');
            $criteria = SurveyCriterion::active()
                ->forType((string) $type)
                ->get()
                ->keyBy(fn (SurveyCriterion $criterion) => (string) $criterion->id);
            $answers = $this->input('answers', []);
            if (!is_array($answers)) {
                return;
            }

            foreach ($answers as $criterionId => $value) {
                $key = (string) $criterionId;
                $criterion = $criteria->get($key);
                if (!$criterion) {
                    $validator->errors()->add(
                        "answers.{$key}",
                        'Kriteria survei tidak dikenal atau sudah tidak aktif.'
                    );
                    continue;
                }

                $inputType = CriterionInputType::tryFrom(
                    (string) $criterion->getRawOriginal('input_type')
                );
                $valid = match ($inputType) {
                    CriterionInputType::BOOLEAN => is_bool($value),
                    CriterionInputType::SELECT => is_string($value)
                        && in_array($value, $criterion->options ?? [], true),
                    CriterionInputType::TEXT => is_string($value)
                        && mb_strlen($value) <= 1000,
                    default => false,
                };

                if (!$valid) {
                    $validator->errors()->add(
                        "answers.{$key}",
                        match ($inputType) {
                            CriterionInputType::BOOLEAN => 'Jawaban harus berupa true atau false.',
                            CriterionInputType::SELECT => 'Jawaban harus salah satu pilihan kriteria.',
                            CriterionInputType::TEXT => 'Jawaban teks maksimal 1000 karakter.',
                            default => 'Tipe kriteria survei tidak valid.',
                        }
                    );
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'recommendation.required' => 'Rekomendasi survei wajib dipilih.',
            'recommendation.in' => 'Rekomendasi survei tidak valid.',
            'status_note.required_if' => 'Catatan wajib diisi bila pengajuan perlu dilengkapi.',
            'latitude.between' => 'Latitude harus berada dalam rentang Indonesia (-11 sampai 6).',
            'longitude.between' => 'Longitude harus berada dalam rentang Indonesia (95 sampai 141).',
            'photos.max' => 'Maksimal lima foto survei.',
            'photos.*.image' => 'Lampiran survei harus berupa foto JPG atau PNG.',
            'photos.*.mimes' => 'Format foto survei harus JPG atau PNG.',
            'photos.*.max' => 'Ukuran setiap foto maksimal 10 MB.',
        ];
    }
}
