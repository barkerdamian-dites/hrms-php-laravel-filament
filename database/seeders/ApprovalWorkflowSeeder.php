<?php

namespace Database\Seeders;

use App\Enums\ApproverType;
use App\Enums\EmploymentActionType;
use App\Models\ApprovalWorkflow;
use BezhanSalleh\FilamentShield\Support\Utils;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

/**
 * Default approval chains: line manager → HR, with final sign-off by an administrator
 * for the actions with the most serious consequences.
 */
class ApprovalWorkflowSeeder extends Seeder
{
    public function run(): void
    {
        $hr = Role::where('name', 'HR Manager')->where('guard_name', 'web')->first();
        $admin = Role::where('name', Utils::getSuperAdminName())->where('guard_name', 'web')->first();

        foreach (EmploymentActionType::cases() as $type) {
            $steps = [
                ['name' => 'Line manager', 'approver_type' => ApproverType::DirectManager],
                ['name' => 'HR review', 'approver_type' => ApproverType::Role, 'role_id' => $hr?->id],
            ];

            if (in_array($type, [EmploymentActionType::Promotion, EmploymentActionType::Demotion, EmploymentActionType::Suspension, EmploymentActionType::Termination, EmploymentActionType::Transfer], true)) {
                $steps[] = ['name' => 'Final approval', 'approver_type' => ApproverType::Role, 'role_id' => $admin?->id];
            }

            $workflow = ApprovalWorkflow::firstOrCreate(
                ['action_type' => $type, 'ministry_id' => null],
                ['name' => $type->label().' approval', 'is_active' => true],
            );

            if ($workflow->steps()->doesntExist()) {
                foreach ($steps as $index => $step) {
                    $workflow->steps()->create([...$step, 'step' => $index + 1]);
                }
            }
        }
    }
}
