<?php

namespace Modules\Adverts\Http\Controllers\Admin\Extends\Action\Nedvijimost;

use Illuminate\Support\Arr;
use Modules\Adverts\Model\Listing\Model as Listing;
use Modules\Adverts\Model\ListingRoom\Model as ListingRoom;
use Modules\Entity\Actions\Base\UpdateAction as BaseUpdateAction;

class UpdateAction extends BaseUpdateAction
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
        $rooms = [];
        $hadSlider = $this->request->has('slider_images');
        $origSlider = $this->request->input('slider_images');
        $hadExisting = $this->request->has('existing_slider_images');
        $origExisting = $this->request->input('existing_slider_images');

        try {
            foreach (array_values($propertyTypes) as $k => $item) {
                $itemRooms = $item['rooms'] ?? [];

                $childData = Arr::except($item, ['id', 'rooms', 'slider_images', 'existing_slider_images']);
                $childData['parent_id'] = $this->model->id;
                $childData['user_id'] = $this->model->user_id;
                $childData['ads_category_id'] = $this->model->ads_category_id;
                $childData['status'] = $this->model->status ?: 'active';
                $childData['sort_order'] = $k;

                $childModel = ! empty($item['id'])
                    ? (new Listing)->newFromBuilder(['id' => (int) $item['id']])
                    : new Listing;

                $this->swapRequestSlider($item);
                $savedChild = parent::saveMain($childData, $childModel);

                foreach (array_values($itemRooms) as $roomKey => $singleRoom) {
                    $rooms[] = [
                        'id' => $singleRoom['id'] ?? null,
                        ...$singleRoom,
                        'listing_id' => $savedChild->id,
                        'sort_order' => $roomKey,
                    ];
                }
            }
        } finally {
            $this->restoreRequestSlider($hadSlider, $origSlider, $hadExisting, $origExisting);
        }

        if ($rooms !== []) {
            ListingRoom::upsert(
                $rooms,
                ['id'],
                ['listing_id', 'name', 'num', 'persons', 'price', 'sort_order']
            );
        }
    }

    private function swapRequestSlider(array $item): void
    {
        $this->request->request->remove('slider_images');
        $this->request->request->remove('existing_slider_images');

        if (! empty($item['slider_images'])) {
            $this->request->merge(['slider_images' => $item['slider_images']]);
        }

        if (! empty($item['existing_slider_images'])) {
            $this->request->merge(['existing_slider_images' => $item['existing_slider_images']]);
        }
    }

    private function restoreRequestSlider(bool $hadSlider, mixed $origSlider, bool $hadExisting, mixed $origExisting): void
    {
        $this->request->request->remove('slider_images');
        $this->request->request->remove('existing_slider_images');

        if ($hadSlider) {
            $this->request->merge(['slider_images' => $origSlider]);
        }

        if ($hadExisting) {
            $this->request->merge(['existing_slider_images' => $origExisting]);
        }
    }
}
