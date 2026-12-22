<?php

namespace Database\Seeders;

use App\Enums\ApplicantStatus;
use App\Models\HiringWorkflow;
use App\Services\LeaveApprovalChain;
use BezhanSalleh\FilamentShield\Support\Utils;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

/** A starting hiring workflow for all ministries: HR screens and interviews, an administrator signs off. */
class HiringWorkflowSeeder extends Seeder
{
    public function run(): void
    {
        $hr = Role::where('name', 'HR Manager')->where('guard_name', 'web')->first();
        $admin = Role::where('name', Utils::getSuperAdminName())->where('guard_name', 'web')->first();

        if (! $hr || ! $admin) {
            return;
        }

        $stage = fn (string $name, ApplicantStatus $status, Role $role): array => [
            'name' => $name, 'applicant_status' => $status->value, 'type' => LeaveApprovalChain::TYPE_ROLE, 'role_id' => $role->id,
        ];

        HiringWorkflow::firstOrCreate(['ministry_id' => null], [
            'name' => 'Standard hiring',
            'is_active' => true,
            'required_documents' => ['Police certificate of character'],
            'steps' => [
                $stage('HR screening', ApplicantStatus::Screening, $hr),
                [...$stage('Interview', ApplicantStatus::Interview, $hr), 'is_shortlisted' => true],
                $stage('Final approval', ApplicantStatus::Offer, $admin),
            ],
        ]);
    }
}
