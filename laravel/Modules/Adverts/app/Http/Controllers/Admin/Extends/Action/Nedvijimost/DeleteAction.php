<?php

namespace Modules\Adverts\Http\Controllers\Admin\Extends\Action\Nedvijimost;

use Modules\Adverts\Http\Controllers\Admin\Extends\Action\AdvertDeleteAction;
use Modules\Adverts\Model\ListingRoom\Model as ListingRoom;

class DeleteAction extends AdvertDeleteAction
{
    public function run(): void
    {
        $this->model->features()->detach();
        $this->model->propertyTypes()->delete();

        parent::run();
    }

    public function deletePropertyType(int $propertyTypeId): bool
    {
        return $this->model->propertyTypes()
            ->whereKey($propertyTypeId)
            ->delete() > 0;
    }

    public function deleteRoom(int $roomId): bool
    {
        return ListingRoom::whereKey($roomId)
            ->whereHas('propertyType', fn ($q) => $q->where('listing_id', $this->model->id))
            ->delete() > 0;
    }
}
