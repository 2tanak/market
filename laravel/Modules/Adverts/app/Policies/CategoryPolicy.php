<?php

namespace Modules\Adverts\Policies;

use Illuminate\Auth\Access\HandlesAuthorization;
use Modules\Adverts\Model\Category\Model as Category;
use Modules\Auth\Model\Users\Model as User;

class CategoryPolicy
{
    use HandlesAuthorization;

    public function list(User $user): bool
    {
        return $user->can('view_category');
    }

    public function create(User $user): bool
    {
        return $user->can('create_category');
    }

    public function update(User $user, Category $category): bool
    {
        return $user->can('update_category');
    }

    public function delete(User $user, Category $category): bool
    {
        return $user->can('delete_category');
    }
}
