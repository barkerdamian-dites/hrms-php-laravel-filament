<?php

declare(strict_types=1);

namespace App\Policies;

use Illuminate\Foundation\Auth\User as AuthUser;
use App\Models\Ministry;
use Illuminate\Auth\Access\HandlesAuthorization;

class MinistryPolicy
{
    use HandlesAuthorization;
    
    public function viewAny(AuthUser $authUser): bool
    {
        return $authUser->can('ViewAny:Ministry');
    }

    public function view(AuthUser $authUser, Ministry $ministry): bool
    {
        return $authUser->can('View:Ministry');
    }

    public function create(AuthUser $authUser): bool
    {
        return $authUser->can('Create:Ministry');
    }

    public function update(AuthUser $authUser, Ministry $ministry): bool
    {
        return $authUser->can('Update:Ministry');
    }

    public function delete(AuthUser $authUser, Ministry $ministry): bool
    {
        return $authUser->can('Delete:Ministry');
    }

}