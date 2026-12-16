<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\JobPosition;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class JobPositionPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:JobPosition');
    }

    public function view(AuthUser $authUser, JobPosition $jobPosition): bool
    {
        return $authUser->can('View:JobPosition');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:JobPosition');
    }

    public function update(AuthUser $authUser, JobPosition $jobPosition): bool
    {
        return $authUser->can('Update:JobPosition');
    }

    public function delete(AuthUser $authUser, JobPosition $jobPosition): bool
    {
        return $authUser->can('Delete:JobPosition');
    }
}
