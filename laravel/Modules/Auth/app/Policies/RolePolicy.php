<?php

namespace Modules\Auth\Policies;

use Illuminate\Auth\Access\HandlesAuthorization;
use Modules\Auth\Model\Role\Model as Role;
use Modules\Auth\Model\Users\Model as User;

class RolePolicy
{
    use HandlesAuthorization;

    public function list(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function create(User $user): bool
    {
        return $user->hasRole('admin');
    }

    public function update(User $user, Role $role): bool
    {
        return $user->hasRole('admin');
    }

    public function delete(User $user, Role $role): bool
    {
        return $user->hasRole('admin');
    }
}
