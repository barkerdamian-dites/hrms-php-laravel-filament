<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\HiringWorkflow;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class HiringWorkflowPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:HiringWorkflow');
    }

    public function view(AuthUser $authUser, HiringWorkflow $hiringWorkflow): bool
    {
        return $authUser->can('View:HiringWorkflow');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:HiringWorkflow');
    }

    public function update(AuthUser $authUser, HiringWorkflow $hiringWorkflow): bool
    {
        return $authUser->can('Update:HiringWorkflow');
    }

    public function delete(AuthUser $authUser, HiringWorkflow $hiringWorkflow): bool
    {
        return $authUser->can('Delete:HiringWorkflow');
    }
}
