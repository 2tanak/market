<?php

namespace Modules\Adverts\Http\Controllers\Admin\Extends\Action;

use Illuminate\Support\Arr;
use Modules\Adverts\Model\ListingPropertyType\Model as PropertyType;
use Modules\Adverts\Model\ListingRoom\Model as ListingRoom;
use Modules\Entity\Actions\Base\UpdateAction as BaseUpdateAction;

class AdvertUpdateAction extends BaseUpdateAction
{
    protected function afterSave(): void
    {
        $this->model->features()->sync($this->request->input('features', []));

        if ($this->request->has('property_types')) {
            $this->syncPropertyTypes($this->request->input('property_types', []));
        }
    }

    private function syncPropertyTypes(array $propertyTypes): void
    {
        $types = [];
        $rooms = [];

        foreach ($propertyTypes as $k => $item) {
            $room = $item['rooms'] ?? [];

            $type = Arr::except($item, ['rooms']);
            $type['listing_id'] = $this->model->id;
            $type['sort_order'] = $k;
            $types[] = $type;

            foreach ($room as $roomKey => $singleRoom) {
                $singleRoom['listing_property_type_id'] = $item['id'] ?? null;
                $singleRoom['sort_order'] = $roomKey;
                $rooms[] = $singleRoom;
            }
        }

        if ($types !== []) {
            PropertyType::upsert(
                $types,
                ['id'],
                ['listing_id', 'room_type_id', 'num', 'persons', 'price', 'sort_order']
            );
        }

        if ($rooms !== []) {
            ListingRoom::upsert(
                $rooms,
                ['id'],
                ['listing_property_type_id', 'name', 'num', 'persons', 'price', 'sort_order']
            );
        }
    }
}
