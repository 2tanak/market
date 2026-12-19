<?php

namespace Modules\Adverts\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Modules\Adverts\Model\Attribute\Model as Attribute;
use Modules\Adverts\Model\Listing\Model as Listing;

class ListingController extends Controller
{
    public function show(Listing $listing): View
    {
        $listing->load([
            'category.attributes',
            'user',
            'files',
            'features.category',
            'children.roomType',
            'children.rooms',
            'children.files',
        ]);

        $groupedFeatures = $listing->features
            ->sortBy(fn ($f) => ($f->category?->sort_order ?? 999) * 1000 + $f->sort_order)
            ->groupBy(fn ($f) => $f->category?->name ?? 'Основные удобства');

        $attributeLabels = Attribute::DEFAULT_SLUGS;

        if ($listing->category && $listing->category->attributes) {
            foreach ($listing->category->attributes as $attribute) {
                $attributeLabels[$attribute->slug] = $attribute->name;
            }
        }

        $arBread = [];
        if ($listing->category) {
            $arBread[route('adverts.category', $listing->category)] = $listing->category->name;
        }
        $arBread[''] = $listing->title;

        return view('adverts::public.advert-single', [
            'listing' => $listing,
            'groupedFeatures' => $groupedFeatures,
            'attributeLabels' => $attributeLabels,
            'ar_bread' => $arBread,
            'title' => $listing->title,
            'description' => Str::limit(trim(strip_tags((string) $listing->description)), 160),
        ]);
    }
}
