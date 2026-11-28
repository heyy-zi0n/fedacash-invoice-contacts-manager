<?php

namespace Database\Seeders;

use App\Models\CompanySetting;
use Illuminate\Database\Seeder;

class CompanySettingSeeder extends Seeder
{
    /**
     * Seed the singleton company settings record.
     */
    public function run(): void
    {
        CompanySetting::singleton();
    }
}
