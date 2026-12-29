<?php

namespace Database\Seeders;

use App\Models\Allowance;
use App\Models\Position;
use Database\Seeders\Support\Demo;
use Illuminate\Database\Seeder;

class AllowanceSeeder extends Seeder
{
    public function run(): void
    {
        $allowances = collect([
            'housing' => ['name' => Demo::t('Housing Allowance', 'بەخشینی نیشتەجێبوون', 'بدل السكن'), 'calculation_type' => 'percentage', 'value' => 15],
            'transport' => ['name' => Demo::t('Transport Allowance', 'بەخشینی گواستنەوە', 'بدل النقل'), 'calculation_type' => 'fixed', 'value' => 100],
            'phone' => ['name' => Demo::t('Phone Allowance', 'بەخشینی تەلەفۆن', 'بدل الهاتف'), 'calculation_type' => 'fixed', 'value' => 25],
            'duty' => ['name' => Demo::t('Management Allowance', 'بەخشینی بەڕێوەبردن', 'بدل الإدارة'), 'calculation_type' => 'percentage', 'value' => 10],
            'meals' => ['name' => Demo::t('Meal Allowance', 'بەخشینی خواردن', 'بدل الطعام'), 'calculation_type' => 'fixed', 'value' => 150000],
            'location' => ['name' => Demo::t('Site Allowance', 'بەخشینی شوێنی کار', 'بدل الموقع'), 'calculation_type' => 'percentage', 'value' => 10],
        ])->map(fn (array $allowance, string $icon): Allowance => Allowance::create($allowance + ['icon' => $icon]));

        $managers = ['General Manager', 'HR Manager', 'Chief Accountant', 'IT Manager', 'Operations Manager'];
        $fieldStaff = ['Driver', 'Warehouse Supervisor'];

        foreach (Position::all() as $position) {
            $entitled = match (true) {
                in_array($position->getTranslation('name', 'en'), $managers, true) => ['housing' => 25, 'duty' => 10, 'transport' => 400],
                in_array($position->getTranslation('name', 'en'), $fieldStaff, true) => ['meals' => 150000, 'location' => 10],
                default => ['housing' => 15, 'transport' => 100, 'phone' => 25],
            };

            foreach ($entitled as $key => $value) {
                $position->allowances()->create([
                    'allowance_id' => $allowances[$key]->id,
                    'calculation_type' => $allowances[$key]->calculation_type,
                    'value' => $value,
                ]);
            }
        }
    }
}
