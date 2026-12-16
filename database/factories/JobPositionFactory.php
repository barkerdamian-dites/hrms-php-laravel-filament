<?php

namespace Database\Factories;

use App\Enums\EmploymentType;
use App\Enums\JobPositionStatus;
use App\Models\JobPosition;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobPosition>
 */
class JobPositionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->unique()->jobTitle(),
            'location' => fake()->city(),
            'employment_type' => fake()->randomElement(EmploymentType::cases()),
            'salary_range' => '$'.fake()->numberBetween(800, 1500).' - $'.fake()->numberBetween(1600, 3000).' / month',
            'description' => fake()->paragraphs(3, true),
            'requirements' => fake()->paragraphs(2, true),
            'status' => JobPositionStatus::Draft,
            'closes_at' => now()->addMonth()->toDateString(),
        ];
    }

    public function published(): static
    {
        return $this->state(fn (): array => [
            'status' => JobPositionStatus::Published,
            'published_at' => now(),
        ]);
    }

    public function closed(): static
    {
        return $this->state(fn (): array => ['status' => JobPositionStatus::Closed]);
    }

    public function expired(): static
    {
        return $this->published()->state(fn (): array => ['closes_at' => now()->subDay()->toDateString()]);
    }
}
