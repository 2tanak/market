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
                    'num' => 1,
                    'persons' => 6,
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
                    'num' => 1,
                    'persons' => 8,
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
                    'num' => 3,
                    'persons' => 2,
                    'price' => 8000,
                    'rooms' => [
                        ['name' => 'Двухместная спальня', 'description' => 'Стандартный двухместный номер', 'num' => 1, 'persons' => 2, 'price' => 8000],
                    ],
                ],
                [
                    'type' => 'Номер Люкс',
                    'num' => 1,
                    'persons' => 4,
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
                    'num' => 1,
                    'persons' => 4,
                    'price' => 18000,
                    'rooms' => [
                        ['name' => 'Спальня', 'description' => 'Изолированная спальня с двуспальной кроватью', 'num' => 1, 'persons' => 2, 'price' => 11000],
                        ['name' => 'Кухня-гостиная', 'description' => 'Студийная зона с диваном', 'num' => 1, 'persons' => 2, 'price' => 7000],
                    ],
                ],
            ],
        ];

        $listings = Listing::where('ads_category_id', 3)
            ->whereDoesntHave('propertyTypes')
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

                    $propertyType = $listing->propertyTypes()->create([
                        'room_type_id' => $roomType->id,
                        'num' => $typeData['num'],
                        'persons' => $typeData['persons'],
                        'price' => $typeData['price'],
                        'sort_order' => $typeOrder + 1,
                    ]);

                    foreach ($typeData['rooms'] as $roomOrder => $roomData) {
                        $propertyType->rooms()->create([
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
