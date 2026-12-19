<?php

namespace Modules\Adverts\database\seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Adverts\Model\Listing\Model as Listing;
use Modules\Adverts\Model\RoomType\Model as RoomType;

class RoomTypesSeeder extends Seeder
{
    public function run(): void
    {
        // Отвязываем от категории «Недвижимость» (id = 3) атрибуты, которые больше не используются
        $detachedAttrIds = DB::table('attributes')
            ->whereIn('slug', ['rooms', 'property_type', 'building_type'])
            ->pluck('id');

        if ($detachedAttrIds->isNotEmpty()) {
            DB::table('attribute_category')
                ->where('ads_category_id', 3)
                ->whereIn('attribute_id', $detachedAttrIds)
                ->delete();
        }

        $typeNames = [
            'Дом',
            'Коттедж',
            'Вилла',
            'Таунхаус',
            'Апартаменты',
            'Квартира',
            'Гостевой дом',
            'Номер Стандарт',
            'Номер Люкс',
            'Студия',
        ];

        $typesByName = [];
        $order = 1;

        foreach ($typeNames as $name) {
            $roomType = RoomType::updateOrCreate(
                ['slug' => Str::slug($name)],
                [
                    'name' => $name,
                    'sort_order' => $order++,
                ]
            );

            $typesByName[$name] = $roomType;
        }

        $presets = [
            [
                [
                    'type' => 'Дом',
                    'title' => 'Семейный дом с садом',
                    'description' => 'Уютный отдельный дом для компании до 6 человек с собственной террасой.',
                    'price' => 25000,
                    'rooms' => [
                        ['name' => 'Спальня 1', 'description' => 'Двуспальная кровать, вид на сад', 'num' => 1, 'persons' => 2, 'price' => 10000],
                        ['name' => 'Спальня 2', 'description' => 'Две односпальные кровати', 'num' => 1, 'persons' => 2, 'price' => 10000],
                        ['name' => 'Гостиная с диваном', 'description' => 'Раскладной диван и ТВ-зона', 'num' => 1, 'persons' => 2, 'price' => 5000],
                    ],
                ],
            ],
            [
                [
                    'type' => 'Коттедж',
                    'title' => 'Двухэтажный коттедж',
                    'description' => 'Просторный коттедж с мастер-спальней и гостевыми комнатами на втором этаже.',
                    'price' => 35000,
                    'rooms' => [
                        ['name' => 'Мастер-спальня', 'description' => 'Кровать King-size и собственный санузел', 'num' => 1, 'persons' => 2, 'price' => 15000],
                        ['name' => 'Гостевая спальня', 'description' => 'Уютная спальня на втором этаже', 'num' => 2, 'persons' => 2, 'price' => 10000],
                    ],
                ],
            ],
            [
                [
                    'type' => 'Номер Стандарт',
                    'title' => 'Номер Стандарт',
                    'description' => 'Комфортный двухместный номер со всеми базовыми удобствами.',
                    'price' => 8000,
                    'rooms' => [
                        ['name' => 'Двухместная спальня', 'description' => 'Стандартный двухместный номер', 'num' => 1, 'persons' => 2, 'price' => 8000],
                    ],
                ],
                [
                    'type' => 'Номер Люкс',
                    'title' => 'Номер Люкс с гостиной',
                    'description' => 'Двухкомнатный люкс с панорамным окном и зоной отдыха.',
                    'price' => 16000,
                    'rooms' => [
                        ['name' => 'Спальня King-Size', 'description' => 'Просторная спальня с панорамным окном', 'num' => 1, 'persons' => 2, 'price' => 10000],
                        ['name' => 'Гостиная зона', 'description' => 'Зона отдыха с раскладным диваном', 'num' => 1, 'persons' => 2, 'price' => 6000],
                    ],
                ],
            ],
            [
                [
                    'type' => 'Апартаменты',
                    'title' => 'Апартаменты с кухней',
                    'description' => 'Светлые апартаменты с изолированной спальней и кухней-гостиной.',
                    'price' => 18000,
                    'rooms' => [
                        ['name' => 'Спальня', 'description' => 'Изолированная спальня с двуспальной кроватью', 'num' => 1, 'persons' => 2, 'price' => 11000],
                        ['name' => 'Кухня-гостиная', 'description' => 'Студийная зона с диваном', 'num' => 1, 'persons' => 2, 'price' => 7000],
                    ],
                ],
            ],
        ];

        $listings = Listing::where('ads_category_id', 3)
            ->whereNull('parent_id')
            ->whereDoesntHave('children')
            ->orderBy('id')
            ->get();

        DB::transaction(function () use ($listings, $presets, $typesByName) {
            foreach ($listings as $index => $listing) {
                $preset = $presets[$index % count($presets)];

                foreach ($preset as $typeOrder => $typeData) {
                    $roomType = $typesByName[$typeData['type']] ?? null;
                    if (! $roomType) {
                        continue;
                    }

                    $child = $listing->children()->create([
                        'user_id' => $listing->user_id,
                        'ads_category_id' => $listing->ads_category_id,
                        'room_type_id' => $roomType->id,
                        'title' => $typeData['title'],
                        'description' => $typeData['description'],
                        'price' => $typeData['price'],
                        'status' => $listing->status ?: 'active',
                        'sort_order' => $typeOrder + 1,
                    ]);

                    foreach ($typeData['rooms'] as $roomOrder => $roomData) {
                        $child->rooms()->create([
                            'name' => $roomData['name'],
                            'description' => $roomData['description'] ?? null,
                            'num' => $roomData['num'],
                            'persons' => $roomData['persons'],
                            'price' => $roomData['price'],
                            'sort_order' => $roomOrder + 1,
                        ]);
                    }
                }
            }
        });
    }
}
