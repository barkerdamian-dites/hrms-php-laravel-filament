<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Allowance;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class AllowancePolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:Allowance');
    }

    public function view(AuthUser $authUser, Allowance $allowance): bool
    {
        return $authUser->can('View:Allowance');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:Allowance');
    }

    public function update(AuthUser $authUser, Allowance $allowance): bool
    {
        return $authUser->can('Update:Allowance');
    }

    public function delete(AuthUser $authUser, Allowance $allowance): bool
    {
        return $authUser->can('Delete:Allowance');
    }
}
