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
        return $user->can('view_attribute');
    }

    public function create(User $user): bool
    {
        return $user->can('create_attribute');
    }

    public function update(User $user, Attribute $attribute): bool
    {
        return $user->can('update_attribute');
    }

    public function delete(User $user, Attribute $attribute): bool
    {
        return $user->can('delete_attribute');
    }
}
