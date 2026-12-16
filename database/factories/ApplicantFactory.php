<?php

namespace Database\Factories;

use App\Enums\ApplicantStatus;
use App\Models\Applicant;
use App\Models\JobPosition;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Applicant>
 */
class ApplicantFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'job_position_id' => JobPosition::factory()->published(),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '+964 750'.fake()->numerify('#######'),
            'cover_letter' => fake()->paragraph(),
            'status' => ApplicantStatus::New,
        ];
    }

    public function hired(): static
    {
        return $this->state(fn (): array => ['status' => ApplicantStatus::Hired]);
    }
}
