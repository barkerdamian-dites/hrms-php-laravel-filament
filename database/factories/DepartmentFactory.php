<?php

namespace Database\Factories;

use App\Models\Department;
use App\Models\Ministry;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Department>
 */
class DepartmentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ministry_id' => Ministry::factory(),
            'name' => ['en' => fake()->unique()->words(2, true).' Department'],
        ];
    }
}
