<?php

namespace Modules\Adverts\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Modules\Adverts\Model\Listing\Model as Listing;
use Modules\Adverts\Model\RoomType\Model as RoomType;
use Modules\Auth\Model\Users\Model as User;
use Modules\Chat\Tests\Support\ChatTestSnapshot;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('update_adverts_rooms')]
#[Group('adverts_rooms')]
#[Group('test_adverts')]
class UpdateAdvertsRoomsTest extends TestCase
{
    private function getAdminUser(): User
    {
        return User::where('blocked', 0)->first() ?? User::firstOrFail();
    }

    private function withDatabaseRollback(callable $callback): void
    {
        $snapshot = ChatTestSnapshot::capture();
        $maxRoomIdBefore = (int) DB::table('listing_rooms')->max('id');
        $maxListingIdBefore = (int) DB::table('listings')->max('id');
        $maxRoomTypeIdBefore = (int) DB::table('room_types')->max('id');

        try {
            $callback($this->getAdminUser());
        } finally {
            DB::table('listing_rooms')->where('id', '>', $maxRoomIdBefore)->delete();
            DB::table('listings')->where('id', '>', $maxListingIdBefore)->delete();
            DB::table('room_types')->where('id', '>', $maxRoomTypeIdBefore)->delete();

            DB::statement('ALTER TABLE listing_rooms AUTO_INCREMENT = ' . ($maxRoomIdBefore + 1));
            DB::statement('ALTER TABLE listings AUTO_INCREMENT = ' . ($maxListingIdBefore + 1));
            DB::statement('ALTER TABLE room_types AUTO_INCREMENT = ' . ($maxRoomTypeIdBefore + 1));

            ChatTestSnapshot::restore($snapshot, 'update_adverts_rooms_test:snapshot', 'update-adverts-rooms-test-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    private function createParentListing(User $user): Listing
    {
        return Listing::create([
            'user_id' => $user->id,
            'ads_category_id' => 3,
            'title' => 'Родительское объявление ' . uniqid(),
            'description' => 'Исходное описание родителя',
            'price' => 50000,
            'status' => 'active',
        ]);
    }

    private function getRoomTypeIds(): array
    {
        $ids = RoomType::orderBy('id')->limit(2)->pluck('id')->all();

        if (count($ids) < 2) {
            $ids[] = RoomType::create(['name' => 'Тест тип 1', 'slug' => 'test-type-1-' . uniqid(), 'sort_order' => 99])->id;
            $ids[] = RoomType::create(['name' => 'Тест тип 2', 'slug' => 'test-type-2-' . uniqid(), 'sort_order' => 100])->id;
        }

        return [$ids[0], $ids[1]];
    }

    #[Test]
    public function test_01_update_listing_without_children(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            $listing = $this->createParentListing($user);
            $newTitle = 'Обновлённый родитель без дочек ' . uniqid();

            $this->actingAs($user)
                ->put(route('adverts.update', $listing), [
                    'title' => $newTitle,
                    'ads_category_id' => 3,
                    'price' => 65000,
                    'status' => 'active',
                    'description' => 'Новое описание без дочек',
                    'lang' => 'ru',
                ])
                ->assertRedirect(route('adverts.edit', $listing) . '?lang=ru')
                ->assertSessionHasNoErrors();

            $listing->refresh();
            $this->assertSame($newTitle, $listing->title);
            $this->assertSame(65000, (int) $listing->price);
            $this->assertSame(0, $listing->children()->count());
            $this->assertSame(0, $listing->rooms()->count());
        });
    }

    #[Test]
    public function test_02_update_with_one_child_without_rooms_is_rejected(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            $listing = $this->createParentListing($user);
            [$roomTypeId1] = $this->getRoomTypeIds();

            // 1. Ключ rooms вообще отсутствует
            $this->actingAs($user)
                ->put(route('adverts.update', $listing), [
                    'title' => $listing->title,
                    'ads_category_id' => 3,
                    'price' => 50000,
                    'status' => 'active',
                    'description' => $listing->description,
                    'property_types' => [
                        [
                            'room_type_id' => $roomTypeId1,
                            'title' => 'Дочерний дом без комнат',
                            'description' => 'Описание дома без комнат',
                            'price' => 20000,
                        ],
                    ],
                ])
                ->assertSessionHasErrors(['property_types.0.rooms']);

            // 2. Ключ rooms передан пустым массивом []
            $this->actingAs($user)
                ->put(route('adverts.update', $listing), [
                    'title' => $listing->title,
                    'ads_category_id' => 3,
                    'price' => 50000,
                    'status' => 'active',
                    'description' => $listing->description,
                    'property_types' => [
                        [
                            'room_type_id' => $roomTypeId1,
                            'title' => 'Дочерний дом с пустым rooms',
                            'description' => 'Описание дома',
                            'price' => 20000,
                            'rooms' => [],
                        ],
                    ],
                ])
                ->assertSessionHasErrors(['property_types.0.rooms']);

            $this->assertSame(0, $listing->children()->count());
        });
    }

    #[Test]
    public function test_03_update_with_one_child_and_two_rooms(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            $listing = $this->createParentListing($user);
            [$roomTypeId1, $roomTypeId2] = $this->getRoomTypeIds();

            // Шаг 1: добавляем 1 дочернее объявление и 2 комнаты при обновлении родителя
            $this->actingAs($user)
                ->put(route('adverts.update', $listing), [
                    'title' => $listing->title,
                    'ads_category_id' => 3,
                    'price' => 50000,
                    'status' => 'active',
                    'description' => $listing->description,
                    'lang' => 'ru',
                    'property_types' => [
                        [
                            'room_type_id' => $roomTypeId1,
                            'title' => 'Коттедж у озера',
                            'description' => 'Просторное жильё с террасой',
                            'price' => 35000,
                            'rooms' => [
                                ['name' => 'Спальня 1', 'num' => 1, 'persons' => 2, 'price' => 15000],
                                ['name' => 'Спальня 2', 'num' => 2, 'persons' => 3, 'price' => 20000],
                            ],
                        ],
                    ],
                ])
                ->assertRedirect(route('adverts.edit', $listing) . '?lang=ru')
                ->assertSessionHasNoErrors();

            $children = $listing->children()->with('rooms')->get();
            $this->assertCount(1, $children);

            $child = $children[0];
            $this->assertSame($roomTypeId1, (int) $child->room_type_id);
            $this->assertSame('Коттедж у озера', $child->title);
            $this->assertSame('Просторное жильё с террасой', $child->description);
            $this->assertSame(35000, (int) $child->price);
            $this->assertSame(0, (int) $child->sort_order);
            $this->assertCount(2, $child->rooms);
            $this->assertSame('Спальня 1', $child->rooms[0]->name);
            $this->assertSame('Спальня 2', $child->rooms[1]->name);

            // Шаг 2: обновляем это же дочернее объявление и его 2 комнаты по id (без дублей)
            $room1Id = $child->rooms[0]->id;
            $room2Id = $child->rooms[1]->id;

            $this->actingAs($user)
                ->put(route('adverts.update', $listing), [
                    'title' => $listing->title,
                    'ads_category_id' => 3,
                    'price' => 55000,
                    'status' => 'active',
                    'description' => $listing->description,
                    'lang' => 'ru',
                    'property_types' => [
                        [
                            'id' => $child->id,
                            'room_type_id' => $roomTypeId2,
                            'title' => 'Коттедж Люкс обновлённый',
                            'description' => 'Обновлённое описание коттеджа',
                            'price' => 42000,
                            'rooms' => [
                                ['id' => $room1Id, 'name' => 'Мастер-спальня', 'num' => 1, 'persons' => 2, 'price' => 18000],
                                ['id' => $room2Id, 'name' => 'Детская', 'num' => 1, 'persons' => 4, 'price' => 24000],
                            ],
                        ],
                    ],
                ])
                ->assertRedirect(route('adverts.edit', $listing) . '?lang=ru')
                ->assertSessionHasNoErrors();

            $updatedChildren = $listing->children()->with('rooms')->get();
            $this->assertCount(1, $updatedChildren);
            $this->assertSame($child->id, $updatedChildren[0]->id);
            $this->assertSame($roomTypeId2, (int) $updatedChildren[0]->room_type_id);
            $this->assertSame('Коттедж Люкс обновлённый', $updatedChildren[0]->title);
            $this->assertSame('Обновлённое описание коттеджа', $updatedChildren[0]->description);
            $this->assertSame(42000, (int) $updatedChildren[0]->price);

            $this->assertCount(2, $updatedChildren[0]->rooms);
            $this->assertSame($room1Id, $updatedChildren[0]->rooms[0]->id);
            $this->assertSame('Мастер-спальня', $updatedChildren[0]->rooms[0]->name);
            $this->assertSame(18000, (int) $updatedChildren[0]->rooms[0]->price);
            $this->assertSame($room2Id, $updatedChildren[0]->rooms[1]->id);
            $this->assertSame('Детская', $updatedChildren[0]->rooms[1]->name);
            $this->assertSame(4, (int) $updatedChildren[0]->rooms[1]->persons);
        });
    }

    #[Test]
    public function test_04_update_with_two_children_each_having_two_rooms(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            $listing = $this->createParentListing($user);
            [$roomTypeId1, $roomTypeId2] = $this->getRoomTypeIds();

            // Шаг 1: сохраняем 2 дочерних объявления, у каждого по 2 комнаты
            $this->actingAs($user)
                ->put(route('adverts.update', $listing), [
                    'title' => $listing->title,
                    'ads_category_id' => 3,
                    'price' => 80000,
                    'status' => 'active',
                    'description' => $listing->description,
                    'lang' => 'ru',
                    'property_types' => [
                        [
                            'room_type_id' => $roomTypeId1,
                            'title' => 'Дом 1',
                            'description' => 'Описание первого дома',
                            'price' => 30000,
                            'rooms' => [
                                ['name' => 'Дом1-Комната1', 'num' => 1, 'persons' => 2, 'price' => 10000],
                                ['name' => 'Дом1-Комната2', 'num' => 1, 'persons' => 3, 'price' => 12000],
                            ],
                        ],
                        [
                            'room_type_id' => $roomTypeId2,
                            'title' => 'Дом 2',
                            'description' => 'Описание второго дома',
                            'price' => 45000,
                            'rooms' => [
                                ['name' => 'Дом2-Комната1', 'num' => 2, 'persons' => 2, 'price' => 15000],
                                ['name' => 'Дом2-Комната2', 'num' => 1, 'persons' => 4, 'price' => 20000],
                            ],
                        ],
                    ],
                ])
                ->assertRedirect(route('adverts.edit', $listing) . '?lang=ru')
                ->assertSessionHasNoErrors();

            $children = $listing->children()->with('rooms')->get();
            $this->assertCount(2, $children);

            $child1 = $children[0];
            $child2 = $children[1];

            $this->assertSame('Дом 1', $child1->title);
            $this->assertSame(0, (int) $child1->sort_order);
            $this->assertCount(2, $child1->rooms);
            $this->assertSame(['Дом1-Комната1', 'Дом1-Комната2'], $child1->rooms->pluck('name')->all());
            $this->assertSame([$child1->id, $child1->id], $child1->rooms->pluck('listing_id')->all());

            $this->assertSame('Дом 2', $child2->title);
            $this->assertSame(1, (int) $child2->sort_order);
            $this->assertCount(2, $child2->rooms);
            $this->assertSame(['Дом2-Комната1', 'Дом2-Комната2'], $child2->rooms->pluck('name')->all());
            $this->assertSame([$child2->id, $child2->id], $child2->rooms->pluck('listing_id')->all());

            // Шаг 2: обновляем оба дочерних и все 4 комнаты по их id
            $this->actingAs($user)
                ->put(route('adverts.update', $listing), [
                    'title' => $listing->title,
                    'ads_category_id' => 3,
                    'price' => 90000,
                    'status' => 'active',
                    'description' => $listing->description,
                    'lang' => 'ru',
                    'property_types' => [
                        [
                            'id' => $child1->id,
                            'room_type_id' => $roomTypeId1,
                            'title' => 'Дом 1 обновлён',
                            'description' => 'Новое описание дома 1',
                            'price' => 33000,
                            'rooms' => [
                                ['id' => $child1->rooms[0]->id, 'name' => 'Дом1-Комната1-new', 'num' => 1, 'persons' => 2, 'price' => 11000],
                                ['id' => $child1->rooms[1]->id, 'name' => 'Дом1-Комната2-new', 'num' => 2, 'persons' => 3, 'price' => 14000],
                            ],
                        ],
                        [
                            'id' => $child2->id,
                            'room_type_id' => $roomTypeId2,
                            'title' => 'Дом 2 обновлён',
                            'description' => 'Новое описание дома 2',
                            'price' => 48000,
                            'rooms' => [
                                ['id' => $child2->rooms[0]->id, 'name' => 'Дом2-Комната1-new', 'num' => 2, 'persons' => 2, 'price' => 16000],
                                ['id' => $child2->rooms[1]->id, 'name' => 'Дом2-Комната2-new', 'num' => 1, 'persons' => 5, 'price' => 22000],
                            ],
                        ],
                    ],
                ])
                ->assertRedirect(route('adverts.edit', $listing) . '?lang=ru')
                ->assertSessionHasNoErrors();

            $updated = $listing->children()->with('rooms')->get();
            $this->assertCount(2, $updated);
            $this->assertSame('Дом 1 обновлён', $updated[0]->title);
            $this->assertSame(['Дом1-Комната1-new', 'Дом1-Комната2-new'], $updated[0]->rooms->pluck('name')->all());
            $this->assertSame([$child1->id, $child1->id], $updated[0]->rooms->pluck('listing_id')->all());

            $this->assertSame('Дом 2 обновлён', $updated[1]->title);
            $this->assertSame(['Дом2-Комната1-new', 'Дом2-Комната2-new'], $updated[1]->rooms->pluck('name')->all());
            $this->assertSame([$child2->id, $child2->id], $updated[1]->rooms->pluck('listing_id')->all());
        });
    }
}
