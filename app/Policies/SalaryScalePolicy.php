<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SalaryScale;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class SalaryScalePolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:SalaryScale');
    }

    public function view(AuthUser $authUser, SalaryScale $salaryScale): bool
    {
        return $authUser->can('View:SalaryScale');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:SalaryScale');
    }

    public function update(AuthUser $authUser, SalaryScale $salaryScale): bool
    {
        return $authUser->can('Update:SalaryScale');
    }

    public function delete(AuthUser $authUser, SalaryScale $salaryScale): bool
    {
        return $authUser->can('Delete:SalaryScale');
    }
}
