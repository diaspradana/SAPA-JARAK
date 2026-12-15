<?php

namespace Database\Seeders;

use App\Enums\AssistanceType;
use App\Enums\CriterionInputType;
use App\Models\SurveyCriterion;
use Illuminate\Database\Seeder;

class SurveyCriterionSeeder extends Seeder
{
    public function run(): void
    {
        $criteria = [
            ['type' => AssistanceType::RTLH->value, 'label' => 'Kondisi dinding', 'input_type' => CriterionInputType::BOOLEAN->value],
            ['type' => AssistanceType::RTLH->value, 'label' => 'Kondisi lantai', 'input_type' => CriterionInputType::BOOLEAN->value],
            ['type' => AssistanceType::RTLH->value, 'label' => 'Kondisi atap', 'input_type' => CriterionInputType::BOOLEAN->value],
            ['type' => AssistanceType::RTLH->value, 'label' => 'Kondisi sanitasi/MCK', 'input_type' => CriterionInputType::BOOLEAN->value],
            ['type' => AssistanceType::RTLH->value, 'label' => 'Jumlah penghuni', 'input_type' => CriterionInputType::TEXT->value],
            ['type' => AssistanceType::DISABILITAS->value, 'label' => 'Jenis disabilitas', 'input_type' => CriterionInputType::TEXT->value],
            [
                'type' => AssistanceType::DISABILITAS->value,
                'label' => 'Tingkat ketergantungan',
                'input_type' => CriterionInputType::SELECT->value,
                'options' => ['Mandiri', 'Dibantu sebagian', 'Dibantu penuh'],
            ],
            ['type' => AssistanceType::DISABILITAS->value, 'label' => 'Kebutuhan alat bantu', 'input_type' => CriterionInputType::TEXT->value],
        ];

        foreach ($criteria as $index => $criterion) {
            $values = array_merge([
                'options' => null,
                'sort_order' => $index + 1,
                'is_active' => true,
            ], $criterion);

            SurveyCriterion::updateOrCreate(
                [
                    'type' => $values['type'],
                    'label' => $values['label'],
                ],
                $values,
            );
        }
    }
}
