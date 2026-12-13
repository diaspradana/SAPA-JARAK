<?php

namespace Database\Seeders;

use App\Enums\ForwardTargetType;
use App\Models\ForwardTarget;
use Illuminate\Database\Seeder;

class ForwardTargetSeeder extends Seeder
{
    public function run(): void
    {
        $targets = [
            [
                'name' => 'Dinas RTLH (menunggu konfirmasi)',
                'serves_type' => ForwardTargetType::RTLH->value,
            ],
            [
                'name' => 'Dinas Disabilitas (menunggu konfirmasi)',
                'serves_type' => ForwardTargetType::DISABILITAS->value,
            ],
        ];

        foreach ($targets as $target) {
            ForwardTarget::updateOrCreate(
                ['name' => $target['name']],
                array_merge([
                    'email' => null,
                    'phone' => null,
                    'address' => null,
                    'is_active' => true,
                ], $target),
            );
        }
    }
}
