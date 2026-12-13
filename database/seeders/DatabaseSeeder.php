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
            UserSeeder::class,
            SurveyCriterionSeeder::class,
            DocumentRequirementSeeder::class,
            ForwardTargetSeeder::class,
            ApplicationSeeder::class,
            SettingSeeder::class,
        ]);
    }
}
