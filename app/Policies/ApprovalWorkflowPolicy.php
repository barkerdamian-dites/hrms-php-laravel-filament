<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ApprovalWorkflow;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Foundation\Auth\User as AuthUser;

class ApprovalWorkflowPolicy
{
    use HandlesAuthorization;

    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:ApprovalWorkflow');
    }

    public function view(AuthUser $authUser, ApprovalWorkflow $record): bool
    {
        return $authUser->can('View:ApprovalWorkflow');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:ApprovalWorkflow');
    }

    public function update(AuthUser $authUser, ApprovalWorkflow $record): bool
    {
        return $authUser->can('Update:ApprovalWorkflow');
    }

    public function delete(AuthUser $authUser, ApprovalWorkflow $record): bool
    {
        return $authUser->can('Delete:ApprovalWorkflow');
    }
}
