<?php

namespace Database\Factories;

use App\Enums\ApproverType;
use App\Enums\EmploymentActionType;
use App\Models\ApprovalWorkflow;
use Illuminate\Database\Eloquent\Factories\Factory;
use Spatie\Permission\Models\Role;

/**
 * @extends Factory<ApprovalWorkflow>
 */
class ApprovalWorkflowFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->words(3, true).' approval',
            'action_type' => fake()->randomElement(EmploymentActionType::cases()),
            'ministry_id' => null,
            'is_active' => true,
        ];
    }

    public function forType(EmploymentActionType $type): static
    {
        return $this->state(fn (): array => ['action_type' => $type]);
    }

    /** Direct manager first, then anyone with the given role. */
    public function withManagerThenRole(Role $role): static
    {
        return $this->afterCreating(function (ApprovalWorkflow $workflow) use ($role): void {
            $workflow->steps()->createMany([
                ['step' => 1, 'name' => 'Line manager', 'approver_type' => ApproverType::DirectManager],
                ['step' => 2, 'name' => $role->name, 'approver_type' => ApproverType::Role, 'role_id' => $role->id],
            ]);
        });
    }

    public function withRoleStep(Role $role): static
    {
        return $this->afterCreating(function (ApprovalWorkflow $workflow) use ($role): void {
            $workflow->steps()->create(['step' => 1, 'name' => $role->name, 'approver_type' => ApproverType::Role, 'role_id' => $role->id]);
        });
    }
}
