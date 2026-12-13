<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call([
            HamletSeeder::class,
            SurveyCriterionSeeder::class,
            DocumentRequirementSeeder::class,
            ForwardTargetSeeder::class,
            SettingSeeder::class,
        ]);

        if (app()->environment(['local', 'testing'])) {
            $this->call([
                UserSeeder::class,
                ApplicationSeeder::class,
            ]);
        }
    }
}
