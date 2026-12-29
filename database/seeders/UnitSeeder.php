<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Ministry;
use Database\Seeders\Support\Demo;
use Illuminate\Database\Seeder;

/** Two demo units in the Governor's Office: one with a head, one without. */
class UnitSeeder extends Seeder
{
    public function run(): void
    {
        $software = $this->department('Information Technology')?->units()->create(['name' => Demo::t('Software Development Unit', 'یەکەی گەشەپێدانی سۆفتوێر', 'وحدة تطوير البرمجيات')]);
        $engineers = $software?->department->employers()
            ->whereHas('position', fn ($query) => $query->where('name->en', 'Software Engineer'))
            ->orderBy('id')
            ->get() ?? collect();

        $engineers->each(fn ($employee) => $employee->update(['unit_id' => $software->id]));
        $software?->update(['head_employer_id' => $engineers->first()?->id]);

        $this->department('Citizen Services')?->units()->create(['name' => Demo::t('Help Desk Unit', 'یەکەی یارمەتیدان', 'وحدة مكتب المساعدة')]);
    }

    private function department(string $name): ?Department
    {
        return Ministry::governorOffice()->departments()->where('name->en', $name)->first();
    }
}
