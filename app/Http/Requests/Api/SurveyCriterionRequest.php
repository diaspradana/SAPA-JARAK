<?php

namespace App\Http\Requests\Api;

use App\Models\SurveyCriterion;
use App\Models\Verification;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SurveyCriterionRequest extends FormRequest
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
            'label' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            'input_type' => [
                $creating ? 'required' : 'sometimes',
                Rule::in(['boolean', 'select', 'text']),
            ],
            'options' => ['required_if:input_type,select', 'nullable', 'array', 'min:2'],
            'options.*' => ['required', 'string', 'max:255', 'distinct:strict'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $inputType = $this->input('input_type');
            if ($inputType !== null && $inputType !== 'select' && $this->input('options') !== null) {
                $validator->errors()->add('options', 'Options harus null untuk kriteria selain select.');
            }

            $criterionId = $this->route('id');
            if ($criterionId === null || $validator->errors()->isNotEmpty()) {
                return;
            }

            $criterion = SurveyCriterion::query()->find($criterionId);
            if (!$criterion || !$this->criterionIsUsed((int) $criterionId)) {
                return;
            }

            $newLabel = $this->input('label', $criterion->label);
            $newType = $this->input('input_type', $criterion->getRawOriginal('input_type'));
            $newOptions = $this->input('options', $criterion->options);
            if (
                $newLabel !== $criterion->label
                || $newType !== $criterion->getRawOriginal('input_type')
                || $newOptions !== $criterion->options
            ) {
                $validator->errors()->add(
                    'label',
                    'Kriteria yang sudah dipakai tidak dapat mengubah label, tipe, atau options; buat kriteria baru.'
                );
            }
        });
    }

    private function criterionIsUsed(int $criterionId): bool
    {
        foreach (Verification::query()->whereNotNull('answers')->get(['answers']) as $verification) {
            if (array_key_exists((string) $criterionId, $verification->answers ?? [])) {
                return true;
            }
        }

        return false;
    }

    public function messages(): array
    {
        return [
            'type.required' => 'Jenis bantuan wajib dipilih.',
            'type.in' => 'Jenis bantuan tidak valid.',
            'label.required' => 'Label kriteria wajib diisi.',
            'input_type.required' => 'Tipe masukan wajib dipilih.',
            'input_type.in' => 'Tipe masukan tidak valid.',
            'options.required_if' => 'Kriteria select wajib memiliki minimal dua options.',
            'options.min' => 'Kriteria select wajib memiliki minimal dua options.',
            'options.*.distinct' => 'Options kriteria tidak boleh duplikat.',
        ];
    }
}
