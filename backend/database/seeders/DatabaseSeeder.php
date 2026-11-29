<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([PermissionSeeder::class, InstitutionSeeder::class, NotificationTemplateSeeder::class, AcademicSetupSeeder::class, AdmissionSetupSeeder::class, FinanceSetupSeeder::class, RegistrationSetupSeeder::class, ResultsSetupSeeder::class, HrSetupSeeder::class, GraduationSetupSeeder::class]);

        if (app()->environment('local')) {
            $this->call(DemoSeeder::class);
        }
    }
}
