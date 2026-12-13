<?php

namespace Modules\Adverts\Policies;

use Illuminate\Auth\Access\HandlesAuthorization;
use Modules\Adverts\Model\Listing\Model as Listing;
use Modules\Auth\Model\Users\Model as User;

class ListingPolicy
{
    use HandlesAuthorization;

    public function list(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'user']);
    }

    public function create(User $user): bool
    {
        return $user->hasAnyRole(['admin', 'user']);
    }

    public function update(User $user, Listing $listing): bool
    {
        return $user->hasRole('admin')
            || ($user->hasRole('user') && (int) $listing->user_id === (int) $user->id);
    }

    public function delete(User $user, Listing $listing): bool
    {
        return $user->hasRole('admin')
            || ($user->hasRole('user') && (int) $listing->user_id === (int) $user->id);
    }
}
