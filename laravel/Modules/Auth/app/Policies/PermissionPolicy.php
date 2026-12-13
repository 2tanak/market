<?php

namespace Modules\Auth\Policies;

use Illuminate\Auth\Access\HandlesAuthorization;
use Modules\Auth\Model\Permission\Model as Permission;
use Modules\Auth\Model\Users\Model as User;

class PermissionPolicy
{
    use HandlesAuthorization;

    public function list(User $user): bool
    {
        return $user->can('view_permission');
    }

    public function create(User $user): bool
    {
        return $user->can('create_permission');
    }

    public function update(User $user, Permission $permission): bool
    {
        return $user->can('update_permission');
    }

    public function delete(User $user, Permission $permission): bool
    {
        return $user->can('delete_permission');
    }
}
