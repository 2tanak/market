<?php

namespace Modules\Adverts\Model\Listing;

use Illuminate\Database\Eloquent\Collection;
use Modules\Adverts\Model\Category\Model as Category;
use Modules\Adverts\Model\FeatureCategory\Model as FeatureCategory;
use Modules\Adverts\Model\RoomType\Model as RoomType;

trait Presenter
{
    private ?Collection $cachedFeatureCategories = null;

    private ?array $cachedSelectedFeatures = null;

    private ?array $cachedRoomTypesList = null;

    private ?array $cachedFormPropertyTypes = null;

    public function the_excerpt($text)
    {
        $text = preg_replace('~<img(.*)>~siU', '', $text);

        return substr(strip_tags($text), 0, 150);
    }

    public function getTitleAttribute($v)
    {
        return $this->getTransField('title', $v);
    }

    public function getDescriptionAttribute($v)
    {
        return $this->getTransField('description', $v);
    }

    public static function getCategoriesList(): array
    {
        return Category::orderBy('name')->pluck('name', 'id')->toArray();
    }

    public function getCategories(): array
    {
        return self::getCategoriesList();
    }

    public function getSelectedCategory(): mixed
    {
        return old('ads_category_id', $this->ads_category_id);
    }

    public function isRealEstateCategory(): bool
    {
        return (int) $this->getSelectedCategory() === 3;
    }

    public function getStatuses(): array
    {
        return [
            'active' => 'Активно',
            'inactive' => 'Неактивно',
            'sold' => 'Продано',
        ];
    }

    public function getSelectedStatus(): string
    {
        return (string) old('status', $this->status ?: 'active');
    }

    public function getFeatureCategories(): Collection
    {
        if ($this->cachedFeatureCategories === null) {
            $this->cachedFeatureCategories = FeatureCategory::with('features')
                ->orderBy('sort_order')
                ->get();
        }

        return $this->cachedFeatureCategories;
    }

    public function getSelectedFeatures(): array
    {
        if ($this->cachedSelectedFeatures === null) {
            $selected = old(
                'features',
                $this->exists ? $this->features()->pluck('features.id')->toArray() : []
            );

            $this->cachedSelectedFeatures = is_array($selected) ? $selected : [];
        }

        return $this->cachedSelectedFeatures;
    }

    public function hasFeature(int $featureId): bool
    {
        return in_array($featureId, $this->getSelectedFeatures());
    }

    public function getRoomTypesList(): array
    {
        if ($this->cachedRoomTypesList === null) {
            $this->cachedRoomTypesList = RoomType::orderBy('sort_order')
                ->orderBy('name')
                ->get(['id', 'name', 'slug'])
                ->map(fn (RoomType $type) => [
                    'id' => (int) $type->id,
                    'name' => (string) $type->name,
                    'slug' => (string) $type->slug,
                ])
                ->values()
                ->all();
        }

        return $this->cachedRoomTypesList;
    }

    public function getFormPropertyTypes(): array
    {
        if ($this->cachedFormPropertyTypes !== null) {
            return $this->cachedFormPropertyTypes;
        }

        $oldPropertyTypes = old('property_types');
        if (is_array($oldPropertyTypes)) {
            $roomTypesMap = collect($this->getRoomTypesList())->pluck('name', 'id');

            $this->cachedFormPropertyTypes = collect($oldPropertyTypes)
                ->values()
                ->map(function ($item) use ($roomTypesMap) {
                    $roomTypeId = isset($item['room_type_id']) && $item['room_type_id'] !== ''
                        ? (int) $item['room_type_id']
                        : null;
                    $rooms = isset($item['rooms']) && is_array($item['rooms']) ? $item['rooms'] : [];

                    return [
                        'id' => isset($item['id']) && $item['id'] !== '' ? (int) $item['id'] : null,
                        'room_type_id' => $roomTypeId,
                        'name' => (string) ($item['name'] ?? ($roomTypeId ? ($roomTypesMap[$roomTypeId] ?? '') : '')),
                        'num' => (int) ($item['num'] ?? 1),
                        'persons' => (int) ($item['persons'] ?? 1),
                        'price' => (int) ($item['price'] ?? 0),
                        'rooms' => collect($rooms)
                            ->values()
                            ->map(fn ($room) => [
                                'id' => isset($room['id']) && $room['id'] !== '' ? (int) $room['id'] : null,
                                'name' => (string) ($room['name'] ?? ''),
                                'description' => (string) ($room['description'] ?? ''),
                                'num' => (int) ($room['num'] ?? 1),
                                'persons' => (int) ($room['persons'] ?? 1),
                                'price' => (int) ($room['price'] ?? 0),
                            ])
                            ->all(),
                    ];
                })
                ->all();

            return $this->cachedFormPropertyTypes;
        }

        if (! $this->exists) {
            $this->cachedFormPropertyTypes = [];

            return $this->cachedFormPropertyTypes;
        }

        $propertyTypes = $this->relationLoaded('propertyTypes')
            ? $this->propertyTypes->loadMissing(['roomType', 'rooms'])
            : $this->propertyTypes()->with(['roomType', 'rooms'])->get();

        $this->cachedFormPropertyTypes = $propertyTypes
            ->map(fn ($propertyType) => [
                'id' => (int) $propertyType->id,
                'room_type_id' => (int) $propertyType->room_type_id,
                'name' => (string) ($propertyType->roomType?->name ?? ''),
                'num' => (int) $propertyType->num,
                'persons' => (int) $propertyType->persons,
                'price' => (int) $propertyType->price,
                'rooms' => $propertyType->rooms
                    ->map(fn ($room) => [
                        'id' => (int) $room->id,
                        'name' => (string) $room->name,
                        'description' => (string) ($room->description ?? ''),
                        'num' => (int) $room->num,
                        'persons' => (int) $room->persons,
                        'price' => (int) $room->price,
                    ])
                    ->values()
                    ->all(),
            ])
            ->values()
            ->all();

        return $this->cachedFormPropertyTypes;
    }
}
