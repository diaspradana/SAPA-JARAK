<?php

namespace App\Http\Requests\Api;

use App\Models\SurveyCriterion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class ReorderSurveyCriteriaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'type' => ['sometimes', Rule::in(['RTLH', 'DISABILITAS'])],
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'integer', 'distinct', Rule::exists('survey_criteria', 'id')],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $providedIds = array_map('intval', $this->input('ids', []));
            $criteria = SurveyCriterion::query()
                ->whereIn('id', $providedIds)
                ->get(['id', 'type'])
                ->keyBy('id');
            $type = $this->input('type')
                ?? $criteria->get($providedIds[0] ?? 0)?->type?->value;

            if ($type === null) {
                $validator->errors()->add('ids', 'Kriteria untuk urutan tersebut tidak ditemukan.');
                return;
            }

            if ($criteria->contains(fn (SurveyCriterion $criterion) => $criterion->type?->value !== $type)) {
                $validator->errors()->add('ids', 'Semua kriteria harus berasal dari jenis bantuan yang sama.');
                return;
            }

            $activeIds = SurveyCriterion::active()
                ->where('type', $type)
                ->orderBy('id')
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            sort($activeIds);
            $expected = $providedIds;
            sort($expected);

            if ($activeIds !== $expected) {
                $validator->errors()->add(
                    'ids',
                    'Daftar ID harus memuat tepat semua kriteria aktif untuk jenis bantuan yang dipilih.'
                );
            }
        });
    }

    public function messages(): array
    {
        return [
            'type.in' => 'Jenis bantuan tidak valid.',
            'ids.required' => 'Daftar urutan kriteria wajib diisi.',
            'ids.min' => 'Minimal satu kriteria harus diurutkan.',
        ];
    }
}
