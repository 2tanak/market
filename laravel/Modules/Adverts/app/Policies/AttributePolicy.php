<?php

namespace Modules\Adverts\Policies;

use Illuminate\Auth\Access\HandlesAuthorization;
use Modules\Adverts\Model\Attribute\Model as Attribute;
use Modules\Auth\Model\Users\Model as User;

class AttributePolicy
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

    public function update(User $user, Attribute $attribute): bool
    {
        return $user->hasRole('admin');
    }

    public function delete(User $user, Attribute $attribute): bool
    {
        return $user->hasRole('admin');
    }
}
