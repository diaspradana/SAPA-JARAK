<?php

namespace Database\Seeders;

use App\Enums\AssistanceType;
use App\Models\DocumentRequirement;
use Illuminate\Database\Seeder;

class DocumentRequirementSeeder extends Seeder
{
    public function run(): void
    {
        $requirements = [
            [
                'type' => AssistanceType::RTLH->value,
                'doc_type' => 'KTP',
                'label' => 'KTP',
                'is_required' => true,
                'alternative_group' => null,
                'max_files' => 1,
            ],
            [
                'type' => AssistanceType::RTLH->value,
                'doc_type' => 'KK',
                'label' => 'Kartu Keluarga',
                'is_required' => true,
                'alternative_group' => null,
                'max_files' => 1,
            ],
            [
                'type' => AssistanceType::RTLH->value,
                'doc_type' => 'FOTO_RUMAH',
                'label' => 'Foto rumah',
                'is_required' => true,
                'alternative_group' => null,
                'max_files' => 5,
            ],
            [
                'type' => AssistanceType::DISABILITAS->value,
                'doc_type' => 'KTP',
                'label' => 'KTP',
                'is_required' => true,
                'alternative_group' => null,
                'max_files' => 1,
            ],
            [
                'type' => AssistanceType::DISABILITAS->value,
                'doc_type' => 'KK',
                'label' => 'Kartu Keluarga',
                'is_required' => true,
                'alternative_group' => null,
                'max_files' => 1,
            ],
            [
                'type' => AssistanceType::DISABILITAS->value,
                'doc_type' => 'SURAT_DISABILITAS',
                'label' => 'Surat keterangan disabilitas',
                'is_required' => true,
                'alternative_group' => 'proof',
                'max_files' => 1,
            ],
            [
                'type' => AssistanceType::DISABILITAS->value,
                'doc_type' => 'FOTO_KONDISI',
                'label' => 'Foto kondisi penyandang disabilitas',
                'is_required' => true,
                'alternative_group' => 'proof',
                'max_files' => 1,
            ],
        ];

        foreach ($requirements as $requirement) {
            DocumentRequirement::updateOrCreate(
                [
                    'type' => $requirement['type'],
                    'doc_type' => $requirement['doc_type'],
                ],
                $requirement,
            );
        }
    }
}
