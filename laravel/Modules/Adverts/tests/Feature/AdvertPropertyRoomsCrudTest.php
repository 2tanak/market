<?php

namespace Modules\Adverts\Tests\Feature;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Adverts\Http\Controllers\Admin\Extends\Action\Nedvijimost\DeleteAction as NedvijimostDeleteAction;
use Modules\Adverts\Model\Listing\Model as Listing;
use Modules\Adverts\Model\ListingPropertyType\Model as PropertyType;
use Modules\Adverts\Model\ListingRoom\Model as ListingRoom;
use Modules\Adverts\Model\RoomType\Model as RoomType;
use Modules\Auth\Model\Users\Model as User;
use Modules\Chat\Tests\Support\ChatTestSnapshot;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('test_adverts')]
#[Group('check_adverts_rooms')]
class AdvertPropertyRoomsCrudTest extends TestCase
{
    private function getAdminUser(): User
    {
        return User::where('blocked', 0)->first() ?? User::firstOrFail();
    }

    private function withDatabaseRollback(callable $callback): void
    {
        $snapshot = ChatTestSnapshot::capture();
        $maxRoomIdBefore = (int) DB::table('listing_rooms')->max('id');
        $maxPropertyTypeIdBefore = (int) DB::table('listing_property_types')->max('id');
        $maxListingIdBefore = (int) DB::table('listings')->max('id');
        $maxRoomTypeIdBefore = (int) DB::table('room_types')->max('id');

        try {
            $callback($this->getAdminUser());
        } finally {
            DB::table('listing_rooms')->where('id', '>', $maxRoomIdBefore)->delete();
            DB::table('listing_property_types')->where('id', '>', $maxPropertyTypeIdBefore)->delete();
            DB::table('listings')->where('id', '>', $maxListingIdBefore)->delete();
            DB::table('room_types')->where('id', '>', $maxRoomTypeIdBefore)->delete();

            DB::statement('ALTER TABLE listing_rooms AUTO_INCREMENT = ' . ($maxRoomIdBefore + 1));
            DB::statement('ALTER TABLE listing_property_types AUTO_INCREMENT = ' . ($maxPropertyTypeIdBefore + 1));
            DB::statement('ALTER TABLE listings AUTO_INCREMENT = ' . ($maxListingIdBefore + 1));
            DB::statement('ALTER TABLE room_types AUTO_INCREMENT = ' . ($maxRoomTypeIdBefore + 1));

            ChatTestSnapshot::restore($snapshot, 'adverts_rooms_test:snapshot', 'adverts-rooms-test-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    /**
     * @return array{RoomType, RoomType}
     */
    private function createFakeRoomTypes(): array
    {
        $suffix = uniqid();

        $type1 = RoomType::create([
            'name' => 'Тест тип 1 ' . $suffix,
            'slug' => 'test-room-type-1-' . $suffix,
            'sort_order' => 91,
        ]);

        $type2 = RoomType::create([
            'name' => 'Тест тип 2 ' . $suffix,
            'slug' => 'test-room-type-2-' . $suffix,
            'sort_order' => 92,
        ]);

        return [$type1, $type2];
    }

    private function createRealEstateListing(User $user, string $prefix = 'Тест недвижимость'): Listing
    {
        return Listing::create([
            'user_id' => $user->id,
            'ads_category_id' => 3,
            'title' => $prefix . ' ' . uniqid(),
            'description' => 'Тестовое описание',
            'price' => 200000,
            'status' => 'active',
        ]);
    }

    private function basePayload(string $title, array $extra = []): array
    {
        return array_merge([
            'title' => $title,
            'ads_category_id' => 3,
            'price' => 250000,
            'status' => 'active',
            'description' => 'Описание тестового объявления',
        ], $extra);
    }

    #[Test]
    public function test_01_insert_property_types_into_table(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            [$roomType1] = $this->createFakeRoomTypes();
            $listing = $this->createRealEstateListing($user, 'Тест 1 вставка типа');

            $propertyType = PropertyType::create([
                'listing_id' => $listing->id,
                'room_type_id' => $roomType1->id,
                'num' => 2,
                'persons' => 6,
                'price' => 30000,
                'sort_order' => 1,
            ]);

            $this->assertDatabaseHas('listing_property_types', [
                'id' => $propertyType->id,
                'listing_id' => $listing->id,
                'room_type_id' => $roomType1->id,
                'num' => 2,
                'persons' => 6,
                'price' => 30000,
            ]);
        });
    }

    #[Test]
    public function test_02_insert_rooms_into_table(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            [$roomType1] = $this->createFakeRoomTypes();
            $listing = $this->createRealEstateListing($user, 'Тест 2 вставка комнаты');

            $propertyType = PropertyType::create([
                'listing_id' => $listing->id,
                'room_type_id' => $roomType1->id,
                'num' => 1,
                'persons' => 4,
                'price' => 20000,
                'sort_order' => 1,
            ]);

            $room = ListingRoom::create([
                'listing_property_type_id' => $propertyType->id,
                'name' => 'Спальня Тест 2',
                'num' => 1,
                'persons' => 2,
                'price' => 10000,
                'sort_order' => 1,
            ]);

            $this->assertDatabaseHas('listing_rooms', [
                'id' => $room->id,
                'listing_property_type_id' => $propertyType->id,
                'name' => 'Спальня Тест 2',
                'num' => 1,
                'persons' => 2,
                'price' => 10000,
            ]);
        });
    }

    #[Test]
    public function test_03_update_listing_with_existing_type_id_and_no_rooms(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            [$roomType1, $roomType2] = $this->createFakeRoomTypes();
            $listing = $this->createRealEstateListing($user, 'Тест 3 тип с id без комнат');

            $propertyType = $listing->propertyTypes()->create([
                'room_type_id' => $roomType1->id,
                'num' => 1,
                'persons' => 4,
                'price' => 15000,
                'sort_order' => 0,
            ]);

            $this->actingAs($user)
                ->put(route('adverts.update', $listing), $this->basePayload($listing->title, [
                    'property_types' => [
                        [
                            'id' => $propertyType->id,
                            'room_type_id' => $roomType2->id,
                            'num' => 3,
                            'persons' => 8,
                            'price' => 45000,
                        ],
                    ],
                ]))
                ->assertRedirect()
                ->assertSessionHasNoErrors();

            $this->assertSame(1, $listing->propertyTypes()->count());
            $this->assertDatabaseHas('listing_property_types', [
                'id' => $propertyType->id,
                'listing_id' => $listing->id,
                'room_type_id' => $roomType2->id,
                'num' => 3,
                'persons' => 8,
                'price' => 45000,
            ]);
            $this->assertSame(0, ListingRoom::where('listing_property_type_id', $propertyType->id)->count());
        });
    }

    #[Test]
    public function test_04_update_listing_with_existing_type_id_and_existing_room_id(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            [$roomType1] = $this->createFakeRoomTypes();
            $listing = $this->createRealEstateListing($user, 'Тест 4 тип с id и комната с id');

            $propertyType = $listing->propertyTypes()->create([
                'room_type_id' => $roomType1->id,
                'num' => 1,
                'persons' => 4,
                'price' => 20000,
                'sort_order' => 0,
            ]);
            $room = $propertyType->rooms()->create([
                'name' => 'Старая спальня',
                'num' => 1,
                'persons' => 2,
                'price' => 9000,
                'sort_order' => 0,
            ]);

            $this->actingAs($user)
                ->put(route('adverts.update', $listing), $this->basePayload($listing->title, [
                    'property_types' => [
                        [
                            'id' => $propertyType->id,
                            'room_type_id' => $roomType1->id,
                            'num' => 2,
                            'persons' => 6,
                            'price' => 32000,
                            'rooms' => [
                                [
                                    'id' => $room->id,
                                    'name' => 'Обновлённая спальня',
                                    'num' => 2,
                                    'persons' => 3,
                                    'price' => 14000,
                                ],
                            ],
                        ],
                    ],
                ]))
                ->assertRedirect()
                ->assertSessionHasNoErrors();

            $this->assertSame(1, $listing->propertyTypes()->count());
            $this->assertSame(1, ListingRoom::where('listing_property_type_id', $propertyType->id)->count());
            $this->assertDatabaseHas('listing_property_types', [
                'id' => $propertyType->id,
                'num' => 2,
                'persons' => 6,
                'price' => 32000,
            ]);
            $this->assertDatabaseHas('listing_rooms', [
                'id' => $room->id,
                'listing_property_type_id' => $propertyType->id,
                'name' => 'Обновлённая спальня',
                'num' => 2,
                'persons' => 3,
                'price' => 14000,
            ]);
        });
    }

    #[Test]
    public function test_05_update_listing_with_existing_type_id_and_room_without_id(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            [$roomType1] = $this->createFakeRoomTypes();
            $listing = $this->createRealEstateListing($user, 'Тест 5 тип с id и комната без id');

            $propertyType = $listing->propertyTypes()->create([
                'room_type_id' => $roomType1->id,
                'num' => 1,
                'persons' => 4,
                'price' => 20000,
                'sort_order' => 0,
            ]);

            $this->actingAs($user)
                ->put(route('adverts.update', $listing), $this->basePayload($listing->title, [
                    'property_types' => [
                        [
                            'id' => $propertyType->id,
                            'room_type_id' => $roomType1->id,
                            'num' => 1,
                            'persons' => 5,
                            'price' => 22000,
                            'rooms' => [
                                [
                                    'name' => 'Новая комната в старом типе',
                                    'num' => 1,
                                    'persons' => 2,
                                    'price' => 11000,
                                ],
                            ],
                        ],
                    ],
                ]))
                ->assertRedirect()
                ->assertSessionHasNoErrors();

            $this->assertSame(1, $listing->propertyTypes()->count());
            $this->assertDatabaseHas('listing_property_types', [
                'id' => $propertyType->id,
                'persons' => 5,
                'price' => 22000,
            ]);
            $this->assertDatabaseHas('listing_rooms', [
                'listing_property_type_id' => $propertyType->id,
                'name' => 'Новая комната в старом типе',
                'num' => 1,
                'persons' => 2,
                'price' => 11000,
            ]);
        });
    }

    #[Test]
    public function test_06_update_listing_with_type_without_id_and_room_without_id(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            [$roomType1] = $this->createFakeRoomTypes();
            $listing = $this->createRealEstateListing($user, 'Тест 6 тип без id и комната без id');

            $this->actingAs($user)
                ->put(route('adverts.update', $listing), $this->basePayload($listing->title, [
                    'property_types' => [
                        [
                            'room_type_id' => $roomType1->id,
                            'num' => 2,
                            'persons' => 6,
                            'price' => 35000,
                            'rooms' => [
                                [
                                    'name' => 'Новая комната в новом типе',
                                    'num' => 2,
                                    'persons' => 3,
                                    'price' => 17500,
                                ],
                            ],
                        ],
                    ],
                ]))
                ->assertRedirect()
                ->assertSessionHasNoErrors();

            $createdType = $listing->propertyTypes()->first();
            $this->assertNotNull($createdType);
            $this->assertDatabaseHas('listing_property_types', [
                'id' => $createdType->id,
                'listing_id' => $listing->id,
                'room_type_id' => $roomType1->id,
                'num' => 2,
                'persons' => 6,
                'price' => 35000,
            ]);
            $this->assertDatabaseHas('listing_rooms', [
                'listing_property_type_id' => $createdType->id,
                'name' => 'Новая комната в новом типе',
                'num' => 2,
                'persons' => 3,
                'price' => 17500,
            ]);
        });
    }

    #[Test]
    public function test_07_update_listing_with_type_without_id_and_room_with_id(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            [$roomType1, $roomType2] = $this->createFakeRoomTypes();
            $listing = $this->createRealEstateListing($user, 'Тест 7 тип без id и комната с id');

            $existingType = $listing->propertyTypes()->create([
                'room_type_id' => $roomType1->id,
                'num' => 1,
                'persons' => 2,
                'price' => 10000,
                'sort_order' => 0,
            ]);
            $existingRoom = $existingType->rooms()->create([
                'name' => 'Переносимая комната',
                'num' => 1,
                'persons' => 2,
                'price' => 10000,
                'sort_order' => 0,
            ]);

            $this->actingAs($user)
                ->put(route('adverts.update', $listing), $this->basePayload($listing->title, [
                    'property_types' => [
                        [
                            'room_type_id' => $roomType2->id,
                            'num' => 1,
                            'persons' => 4,
                            'price' => 24000,
                            'rooms' => [
                                [
                                    'id' => $existingRoom->id,
                                    'name' => 'Комната в новом типе',
                                    'num' => 1,
                                    'persons' => 4,
                                    'price' => 24000,
                                ],
                            ],
                        ],
                    ],
                ]))
                ->assertRedirect()
                ->assertSessionHasNoErrors();

            $newType = $listing->propertyTypes()->where('id', '!=', $existingType->id)->first();
            $this->assertNotNull($newType);
            $this->assertDatabaseHas('listing_rooms', [
                'id' => $existingRoom->id,
                'listing_property_type_id' => $newType->id,
                'name' => 'Комната в новом типе',
                'persons' => 4,
                'price' => 24000,
            ]);
        });
    }

    #[Test]
    public function test_08_create_listing_without_types_and_rooms(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            $title = 'Тест 8 создание без типов ' . uniqid();

            $this->actingAs($user)
                ->post(route('adverts.store'), $this->basePayload($title))
                ->assertRedirect(route('adverts.index'))
                ->assertSessionHasNoErrors();

            $created = Listing::where('title', $title)->firstOrFail();
            $this->assertSame(0, $created->propertyTypes()->count());
        });
    }

    #[Test]
    public function test_09_create_listing_with_one_type_and_one_room(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            [$roomType1] = $this->createFakeRoomTypes();
            $title = 'Тест 9 создание 1 тип 1 комната ' . uniqid();

            $this->actingAs($user)
                ->post(route('adverts.store'), $this->basePayload($title, [
                    'property_types' => [
                        [
                            'room_type_id' => $roomType1->id,
                            'num' => 1,
                            'persons' => 4,
                            'price' => 25000,
                            'rooms' => [
                                ['name' => 'Спальня 1', 'num' => 1, 'persons' => 2, 'price' => 12000],
                            ],
                        ],
                    ],
                ]))
                ->assertRedirect(route('adverts.index'))
                ->assertSessionHasNoErrors();

            $created = Listing::where('title', $title)->firstOrFail();
            $types = $created->propertyTypes()->with('rooms')->get();
            $this->assertCount(1, $types);
            $this->assertCount(1, $types[0]->rooms);
            $this->assertSame('Спальня 1', $types[0]->rooms[0]->name);
        });
    }

    #[Test]
    public function test_10_create_listing_with_one_type_and_no_rooms(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            [$roomType1] = $this->createFakeRoomTypes();
            $title = 'Тест 10 создание 1 тип без комнат ' . uniqid();

            $this->actingAs($user)
                ->post(route('adverts.store'), $this->basePayload($title, [
                    'property_types' => [
                        [
                            'room_type_id' => $roomType1->id,
                            'num' => 1,
                            'persons' => 6,
                            'price' => 40000,
                        ],
                    ],
                ]))
                ->assertRedirect(route('adverts.index'))
                ->assertSessionHasNoErrors();

            $created = Listing::where('title', $title)->firstOrFail();
            $types = $created->propertyTypes()->with('rooms')->get();
            $this->assertCount(1, $types);
            $this->assertCount(0, $types[0]->rooms);
        });
    }

    #[Test]
    public function test_11_create_listing_with_one_type_and_two_rooms(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            [$roomType1] = $this->createFakeRoomTypes();
            $title = 'Тест 11 создание 1 тип 2 комнаты ' . uniqid();

            $this->actingAs($user)
                ->post(route('adverts.store'), $this->basePayload($title, [
                    'property_types' => [
                        [
                            'room_type_id' => $roomType1->id,
                            'num' => 1,
                            'persons' => 4,
                            'price' => 28000,
                            'rooms' => [
                                ['name' => 'Спальня 1', 'num' => 1, 'persons' => 2, 'price' => 14000],
                                ['name' => 'Спальня 2', 'num' => 1, 'persons' => 2, 'price' => 14000],
                            ],
                        ],
                    ],
                ]))
                ->assertRedirect(route('adverts.index'))
                ->assertSessionHasNoErrors();

            $created = Listing::where('title', $title)->firstOrFail();
            $types = $created->propertyTypes()->with('rooms')->get();
            $this->assertCount(1, $types);
            $this->assertCount(2, $types[0]->rooms);
            $this->assertSame(['Спальня 1', 'Спальня 2'], $types[0]->rooms->pluck('name')->all());
        });
    }

    #[Test]
    public function test_12_create_listing_with_two_types_and_one_room(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            [$roomType1, $roomType2] = $this->createFakeRoomTypes();
            $title = 'Тест 12 создание 2 типа 1 комната ' . uniqid();

            $this->actingAs($user)
                ->post(route('adverts.store'), $this->basePayload($title, [
                    'property_types' => [
                        [
                            'room_type_id' => $roomType1->id,
                            'num' => 1,
                            'persons' => 4,
                            'price' => 20000,
                            'rooms' => [
                                ['name' => 'Единственная комната', 'num' => 1, 'persons' => 2, 'price' => 10000],
                            ],
                        ],
                        [
                            'room_type_id' => $roomType2->id,
                            'num' => 2,
                            'persons' => 6,
                            'price' => 35000,
                        ],
                    ],
                ]))
                ->assertRedirect(route('adverts.index'))
                ->assertSessionHasNoErrors();

            $created = Listing::where('title', $title)->firstOrFail();
            $types = $created->propertyTypes()->with('rooms')->get();
            $this->assertCount(2, $types);
            $this->assertCount(1, $types[0]->rooms);
            $this->assertCount(0, $types[1]->rooms);
        });
    }

    #[Test]
    public function test_13_create_listing_with_two_types_and_two_rooms(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            [$roomType1, $roomType2] = $this->createFakeRoomTypes();
            $title = 'Тест 13 создание 2 типа 2 комнаты ' . uniqid();

            $this->actingAs($user)
                ->post(route('adverts.store'), $this->basePayload($title, [
                    'property_types' => [
                        [
                            'room_type_id' => $roomType1->id,
                            'num' => 1,
                            'persons' => 2,
                            'price' => 15000,
                            'rooms' => [
                                ['name' => 'Комната типа 1', 'num' => 1, 'persons' => 2, 'price' => 15000],
                            ],
                        ],
                        [
                            'room_type_id' => $roomType2->id,
                            'num' => 1,
                            'persons' => 4,
                            'price' => 30000,
                            'rooms' => [
                                ['name' => 'Комната типа 2', 'num' => 1, 'persons' => 4, 'price' => 30000],
                            ],
                        ],
                    ],
                ]))
                ->assertRedirect(route('adverts.index'))
                ->assertSessionHasNoErrors();

            $created = Listing::where('title', $title)->firstOrFail();
            $types = $created->propertyTypes()->with('rooms')->get();
            $this->assertCount(2, $types);
            $this->assertCount(1, $types[0]->rooms);
            $this->assertCount(1, $types[1]->rooms);
            $this->assertSame('Комната типа 1', $types[0]->rooms[0]->name);
            $this->assertSame('Комната типа 2', $types[1]->rooms[0]->name);
        });
    }

    #[Test]
    public function test_14_update_listing_with_two_types_and_two_rooms(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            [$roomType1, $roomType2] = $this->createFakeRoomTypes();
            $listing = $this->createRealEstateListing($user, 'Тест 14 обновление 2 типа 2 комнаты');

            $pt1 = $listing->propertyTypes()->create([
                'room_type_id' => $roomType1->id,
                'num' => 1,
                'persons' => 2,
                'price' => 10000,
                'sort_order' => 0,
            ]);
            $r1 = $pt1->rooms()->create([
                'name' => 'Комната 1 старая',
                'num' => 1,
                'persons' => 2,
                'price' => 10000,
                'sort_order' => 0,
            ]);

            $pt2 = $listing->propertyTypes()->create([
                'room_type_id' => $roomType2->id,
                'num' => 1,
                'persons' => 4,
                'price' => 20000,
                'sort_order' => 1,
            ]);
            $r2 = $pt2->rooms()->create([
                'name' => 'Комната 2 старая',
                'num' => 1,
                'persons' => 4,
                'price' => 20000,
                'sort_order' => 0,
            ]);

            $this->actingAs($user)
                ->put(route('adverts.update', $listing), $this->basePayload($listing->title, [
                    'property_types' => [
                        [
                            'id' => $pt1->id,
                            'room_type_id' => $roomType1->id,
                            'num' => 2,
                            'persons' => 3,
                            'price' => 12000,
                            'rooms' => [
                                [
                                    'id' => $r1->id,
                                    'name' => 'Комната 1 новая',
                                    'num' => 2,
                                    'persons' => 3,
                                    'price' => 12000,
                                ],
                            ],
                        ],
                        [
                            'id' => $pt2->id,
                            'room_type_id' => $roomType2->id,
                            'num' => 3,
                            'persons' => 6,
                            'price' => 26000,
                            'rooms' => [
                                [
                                    'id' => $r2->id,
                                    'name' => 'Комната 2 новая',
                                    'num' => 2,
                                    'persons' => 6,
                                    'price' => 26000,
                                ],
                            ],
                        ],
                    ],
                ]))
                ->assertRedirect()
                ->assertSessionHasNoErrors();

            $this->assertSame(2, $listing->propertyTypes()->count());
            $this->assertDatabaseHas('listing_property_types', ['id' => $pt1->id, 'num' => 2, 'price' => 12000]);
            $this->assertDatabaseHas('listing_property_types', ['id' => $pt2->id, 'num' => 3, 'price' => 26000]);
            $this->assertDatabaseHas('listing_rooms', ['id' => $r1->id, 'name' => 'Комната 1 новая', 'price' => 12000]);
            $this->assertDatabaseHas('listing_rooms', ['id' => $r2->id, 'name' => 'Комната 2 новая', 'price' => 26000]);
        });
    }

    #[Test]
    public function test_15_delete_room_property_type_and_listing(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            [$roomType1, $roomType2] = $this->createFakeRoomTypes();
            $listing = $this->createRealEstateListing($user, 'Тест 15 удаление');

            $pt1 = $listing->propertyTypes()->create([
                'room_type_id' => $roomType1->id,
                'num' => 1,
                'persons' => 4,
                'price' => 20000,
                'sort_order' => 0,
            ]);
            $room1 = $pt1->rooms()->create([
                'name' => 'Удаляемая комната',
                'num' => 1,
                'persons' => 2,
                'price' => 10000,
                'sort_order' => 0,
            ]);
            $room2 = $pt1->rooms()->create([
                'name' => 'Каскадно удаляемая комната',
                'num' => 1,
                'persons' => 2,
                'price' => 10000,
                'sort_order' => 1,
            ]);

            $pt2 = $listing->propertyTypes()->create([
                'room_type_id' => $roomType2->id,
                'num' => 1,
                'persons' => 2,
                'price' => 15000,
                'sort_order' => 1,
            ]);
            $room3 = $pt2->rooms()->create([
                'name' => 'Комната второго типа',
                'num' => 1,
                'persons' => 2,
                'price' => 15000,
                'sort_order' => 0,
            ]);

            $deleteAction = new NedvijimostDeleteAction($listing, Request::create('/'));

            // 1. Удаление одной комнаты по кнопке
            $this->assertTrue($deleteAction->deleteRoom($room1->id));
            $this->assertDatabaseMissing('listing_rooms', ['id' => $room1->id]);
            $this->assertDatabaseHas('listing_rooms', ['id' => $room2->id]);

            // 2. Удаление типа по кнопке (его оставшаяся комната удаляется каскадно)
            $this->assertTrue($deleteAction->deletePropertyType($pt1->id));
            $this->assertDatabaseMissing('listing_property_types', ['id' => $pt1->id]);
            $this->assertDatabaseMissing('listing_rooms', ['id' => $room2->id]);
            $this->assertDatabaseHas('listing_property_types', ['id' => $pt2->id]);

            // 3. Удаление всего объявления через маршрут DELETE /admin/adverts/{listing}
            $this->actingAs($user)
                ->delete(route('adverts.destroy', $listing))
                ->assertRedirect(route('adverts.index'));

            $this->assertDatabaseMissing('listings', ['id' => $listing->id]);
            $this->assertDatabaseMissing('listing_property_types', ['id' => $pt2->id]);
            $this->assertDatabaseMissing('listing_rooms', ['id' => $room3->id]);
        });
    }
}
