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
        return $user->can('view_advert');
    }

    public function create(User $user): bool
    {
        return $user->can('create_advert');
    }

    public function update(User $user, Listing $listing): bool
    {
        return $user->can('update_advert') && (int) $listing->user_id === (int) $user->id;
    }

    public function delete(User $user, Listing $listing): bool
    {
        return $user->can('delete_advert') && (int) $listing->user_id === (int) $user->id;
    }
}
