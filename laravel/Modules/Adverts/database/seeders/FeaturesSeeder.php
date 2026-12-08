<?php

namespace Modules\Adverts\database\seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Str;
use Modules\Adverts\Model\Feature\Model as Feature;
use Modules\Adverts\Model\FeatureCategory\Model as FeatureCategory;
use Modules\Adverts\Model\Listing\Model as Listing;

class FeaturesSeeder extends Seeder
{
    public function run(): void
    {
        $catalog = [
            'Бытовая техника' => [
                ['name' => 'Холодильник', 'in_card' => true],
                ['name' => 'Стиральная машина', 'in_card' => true],
                ['name' => 'Кондиционер', 'in_card' => true],
                ['name' => 'Посудомоечная машина', 'in_card' => false],
                ['name' => 'Микроволновая печь', 'in_card' => false],
                ['name' => 'Телевизор Smart TV', 'in_card' => false],
            ],
            'Мебель и комфорт' => [
                ['name' => 'Wi-Fi / Интернет', 'in_card' => true],
                ['name' => 'Встроенная кухня', 'in_card' => false],
                ['name' => 'Двуспальная кровать', 'in_card' => false],
                ['name' => 'Рабочее место', 'in_card' => false],
                ['name' => 'Балкон / Лоджия', 'in_card' => false],
            ],
            'Дом и инфраструктура' => [
                ['name' => 'Паркинг / Гараж', 'in_card' => true],
                ['name' => 'Лифт', 'in_card' => false],
                ['name' => 'Охраняемый двор', 'in_card' => false],
                ['name' => 'Детская площадка', 'in_card' => false],
            ],
            'Условия проживания' => [
                ['name' => 'Можно с детьми', 'in_card' => false],
                ['name' => 'Можно с животными', 'in_card' => false],
                ['name' => 'Отчётные документы', 'in_card' => false],
            ],
        ];

        $featureIds = [];
        $catOrder = 1;

        foreach ($catalog as $categoryName => $items) {
            $category = FeatureCategory::updateOrCreate(
                ['slug' => Str::slug($categoryName)],
                [
                    'name' => $categoryName,
                    'sort_order' => $catOrder++,
                ]
            );

            $itemOrder = 1;
            foreach ($items as $item) {
                $feature = Feature::updateOrCreate(
                    ['slug' => Str::slug($item['name'])],
                    [
                        'feature_category_id' => $category->id,
                        'name' => $item['name'],
                        'in_card' => $item['in_card'],
                        'sort_order' => $itemOrder++,
                    ]
                );

                $featureIds[] = $feature->id;
            }
        }

        // Привязываем случайный набор удобств ко всем объявлениям категории «Недвижимость» (ads_category_id = 3)
        Listing::where('ads_category_id', 3)->each(function (Listing $listing) use ($featureIds) {
            $randomIds = collect($featureIds)->random(rand(6, 12))->all();
            $listing->features()->syncWithoutDetaching($randomIds);
        });
    }
}
