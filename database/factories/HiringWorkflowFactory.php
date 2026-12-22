<?php

namespace Database\Factories;

use App\Models\HiringWorkflow;
use App\Services\LeaveApprovalChain;
use Illuminate\Database\Eloquent\Factories\Factory;
use Spatie\Permission\Models\Role;

/**
 * @extends Factory<HiringWorkflow>
 */
class HiringWorkflowFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(2, true).' hiring',
            'ministry_id' => null,
            'is_active' => true,
            'steps' => [
                ['name' => 'Screening', 'applicant_status' => 'screening', 'type' => LeaveApprovalChain::TYPE_ROLE, 'role_id' => Role::firstOrCreate(['name' => 'HR Manager', 'guard_name' => 'web'])->id],
            ],
        ];
    }
}
