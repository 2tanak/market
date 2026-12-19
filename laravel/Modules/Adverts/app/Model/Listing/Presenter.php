<?php

namespace Modules\Adverts\Model\Listing;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Modules\Adverts\Model\Category\Model as Category;
use Modules\Adverts\Model\FeatureCategory\Model as FeatureCategory;
use Modules\Adverts\Model\RoomType\Model as RoomType;

trait Presenter
{
    private ?Collection $cachedFeatureCategories = null;

    private ?array $cachedSelectedFeatures = null;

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
        return RoomType::orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug'])
            ->toArray();
    }

    public function getFormPropertyTypes(): array
    {
        if (old('property_types')) {
            return array_values(old('property_types'));
        }

        if (! $this->exists) {
            return [];
        }

        return $this->children()
            ->with(['rooms', 'files' => fn ($q) => $q->where('description', 'slider')])
            ->get()
            ->each(fn ($child) => $child->files->each(
                fn ($file) => $file->setAttribute('url', Storage::disk($file->disk)->url($file->large_path))
            ))
            ->toArray();
    }
}
