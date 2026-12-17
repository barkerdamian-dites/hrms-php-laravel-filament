<?php

namespace Database\Factories;

use App\Enums\EmploymentActionStatus;
use App\Enums\EmploymentActionType;
use App\Models\EmploymentAction;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EmploymentAction>
 */
class EmploymentActionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => EmploymentActionType::Transfer,
            'status' => EmploymentActionStatus::Pending,
            'effective_from' => today()->toDateString(),
            'reason' => fake()->sentence(),
        ];
    }
}
