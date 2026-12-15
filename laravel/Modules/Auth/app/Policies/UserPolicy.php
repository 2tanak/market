<?php

namespace Modules\Auth\Policies;

use Illuminate\Auth\Access\HandlesAuthorization;
use Modules\Auth\Model\Users\Model as User;

class UserPolicy
{
    use HandlesAuthorization;

    public function list(User $user): bool
    {
        return $user->can('view_user');
    }

    public function view(User $user, User $target): bool
    {
        return $user->can('view_user') || (int) $user->id === (int) $target->id;
    }

    public function create(User $user): bool
    {
        return $user->can('create_user');
    }

    public function update(User $user, User $target): bool
    {
        return $user->can('update_user');
    }

    public function delete(User $user, User $target): bool
    {
        return $user->can('delete_user') && (int) $user->id !== (int) $target->id;
    }

    public function viewProfile(User $user, User $target): bool
    {
        return $user->can('view_profile') && (int) $user->id === (int) $target->id;
    }

    public function updateProfile(User $user, User $target): bool
    {
        return $user->can('update_profile') && (int) $user->id === (int) $target->id;
    }
}
