<?php

namespace Database\Factories;

use App\Enums\AllowanceIcon;
use App\Enums\SalaryCalculationType;
use App\Models\Allowance;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Allowance>
 */
class AllowanceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => ['en' => ucfirst(fake()->unique()->word()).' Allowance'],
            'icon' => AllowanceIcon::Other,
            'calculation_type' => SalaryCalculationType::Fixed,
            'value' => 100,
        ];
    }

    public function percentage(float $value): static
    {
        return $this->state(['calculation_type' => SalaryCalculationType::Percentage, 'value' => $value]);
    }
}
