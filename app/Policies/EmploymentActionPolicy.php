<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\EmploymentAction;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class EmploymentActionPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:EmploymentAction');
    }

    public function view(AuthUser $authUser, EmploymentAction $record): bool
    {
        return $authUser->can('View:EmploymentAction');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:EmploymentAction');
    }

    public function update(AuthUser $authUser, EmploymentAction $record): bool
    {
        return $authUser->can('Update:EmploymentAction');
    }

    public function delete(AuthUser $authUser, EmploymentAction $record): bool
    {
        return $authUser->can('Delete:EmploymentAction');
    }
}
