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

#[Group('create_adverts_rooms')]
#[Group('adverts_rooms')]
#[Group('test_adverts')]
class CreateAdvertsRoomsTest extends TestCase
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

            ChatTestSnapshot::restore($snapshot, 'create_adverts_rooms_test:snapshot', 'create-adverts-rooms-test-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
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
    public function test_01_create_listing_without_children(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            $title = 'Новое объявление без дочек ' . uniqid();

            $this->actingAs($user)
                ->post(route('adverts.store'), [
                    'title' => $title,
                    'ads_category_id' => 3,
                    'price' => 45000,
                    'status' => 'active',
                    'description' => 'Описание нового родителя без дочек',
                ])
                ->assertRedirect(route('adverts.index'))
                ->assertSessionHasNoErrors();

            $created = Listing::where('title', $title)->first();
            $this->assertNotNull($created);
            $this->assertNull($created->parent_id);
            $this->assertSame(45000, (int) $created->price);
            $this->assertSame(0, $created->children()->count());
            $this->assertSame(0, $created->rooms()->count());
        });
    }

    #[Test]
    public function test_02_create_with_one_child_without_rooms_is_rejected(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            [$roomTypeId1] = $this->getRoomTypeIds();
            $title1 = 'Новое с дочкой без комнат ' . uniqid();
            $title2 = 'Новое с дочкой пустой rooms ' . uniqid();

            // 1. Ключ rooms отсутствует
            $this->actingAs($user)
                ->post(route('adverts.store'), [
                    'title' => $title1,
                    'ads_category_id' => 3,
                    'price' => 50000,
                    'status' => 'active',
                    'description' => 'Описание родителя',
                    'property_types' => [
                        [
                            'room_type_id' => $roomTypeId1,
                            'title' => 'Дом без комнат',
                            'description' => 'Описание дома без комнат',
                            'price' => 20000,
                        ],
                    ],
                ])
                ->assertSessionHasErrors(['property_types.0.rooms']);

            // 2. Ключ rooms пустой []
            $this->actingAs($user)
                ->post(route('adverts.store'), [
                    'title' => $title2,
                    'ads_category_id' => 3,
                    'price' => 50000,
                    'status' => 'active',
                    'description' => 'Описание родителя',
                    'property_types' => [
                        [
                            'room_type_id' => $roomTypeId1,
                            'title' => 'Дом с пустым rooms',
                            'description' => 'Описание дома',
                            'price' => 20000,
                            'rooms' => [],
                        ],
                    ],
                ])
                ->assertSessionHasErrors(['property_types.0.rooms']);

            $this->assertDatabaseMissing('listings', ['title' => $title1]);
            $this->assertDatabaseMissing('listings', ['title' => $title2]);
        });
    }

    #[Test]
    public function test_03_create_with_one_child_and_two_rooms(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            [$roomTypeId1] = $this->getRoomTypeIds();
            $title = 'Новое с 1 дочкой и 2 комнатами ' . uniqid();

            $this->actingAs($user)
                ->post(route('adverts.store'), [
                    'title' => $title,
                    'ads_category_id' => 3,
                    'price' => 60000,
                    'status' => 'active',
                    'description' => 'База отдыха с одним коттеджем',
                    'property_types' => [
                        [
                            'room_type_id' => $roomTypeId1,
                            'title' => 'Коттедж 1',
                            'description' => 'Уютный коттедж с кухней и спальней',
                            'price' => 30000,
                            'rooms' => [
                                ['name' => 'Кухня', 'num' => 1, 'persons' => 2, 'price' => 10000],
                                ['name' => 'Спальня', 'num' => 1, 'persons' => 2, 'price' => 15000],
                            ],
                        ],
                    ],
                ])
                ->assertRedirect(route('adverts.index'))
                ->assertSessionHasNoErrors();

            $created = Listing::where('title', $title)->firstOrFail();
            $children = $created->children()->with('rooms')->get();

            $this->assertCount(1, $children);
            $child = $children[0];
            $this->assertSame($created->id, (int) $child->parent_id);
            $this->assertSame($roomTypeId1, (int) $child->room_type_id);
            $this->assertSame('Коттедж 1', $child->title);
            $this->assertSame('Уютный коттедж с кухней и спальней', $child->description);
            $this->assertSame(30000, (int) $child->price);
            $this->assertSame(0, (int) $child->sort_order);

            $this->assertCount(2, $child->rooms);
            $this->assertSame(['Кухня', 'Спальня'], $child->rooms->pluck('name')->all());
            $this->assertSame([$child->id, $child->id], $child->rooms->pluck('listing_id')->all());
        });
    }

    #[Test]
    public function test_04_create_with_two_children_each_having_two_rooms(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            [$roomTypeId1, $roomTypeId2] = $this->getRoomTypeIds();
            $title = 'Новое с 2 дочками по 2 комнаты ' . uniqid();

            $this->actingAs($user)
                ->post(route('adverts.store'), [
                    'title' => $title,
                    'ads_category_id' => 3,
                    'price' => 95000,
                    'status' => 'active',
                    'description' => 'Комплекс из двух домов',
                    'property_types' => [
                        [
                            'room_type_id' => $roomTypeId1,
                            'title' => 'Дом 1',
                            'description' => 'Описание дома 1',
                            'price' => 30000,
                            'rooms' => [
                                ['name' => 'Кухня 1', 'num' => 1, 'persons' => 2, 'price' => 10000],
                                ['name' => 'Спальня 1', 'num' => 1, 'persons' => 2, 'price' => 15000],
                            ],
                        ],
                        [
                            'room_type_id' => $roomTypeId2,
                            'title' => 'Дом 2',
                            'description' => 'Описание дома 2',
                            'price' => 45000,
                            'rooms' => [
                                ['name' => 'Кухня 2', 'num' => 1, 'persons' => 4, 'price' => 12000],
                                ['name' => 'Спальня 2', 'num' => 2, 'persons' => 3, 'price' => 18000],
                            ],
                        ],
                    ],
                ])
                ->assertRedirect(route('adverts.index'))
                ->assertSessionHasNoErrors();

            $created = Listing::where('title', $title)->firstOrFail();
            $children = $created->children()->with('rooms')->get();

            $this->assertCount(2, $children);

            $child1 = $children[0];
            $child2 = $children[1];

            $this->assertSame($created->id, (int) $child1->parent_id);
            $this->assertSame('Дом 1', $child1->title);
            $this->assertSame(0, (int) $child1->sort_order);
            $this->assertCount(2, $child1->rooms);
            $this->assertSame(['Кухня 1', 'Спальня 1'], $child1->rooms->pluck('name')->all());
            $this->assertSame([$child1->id, $child1->id], $child1->rooms->pluck('listing_id')->all());

            $this->assertSame($created->id, (int) $child2->parent_id);
            $this->assertSame('Дом 2', $child2->title);
            $this->assertSame(1, (int) $child2->sort_order);
            $this->assertCount(2, $child2->rooms);
            $this->assertSame(['Кухня 2', 'Спальня 2'], $child2->rooms->pluck('name')->all());
            $this->assertSame([$child2->id, $child2->id], $child2->rooms->pluck('listing_id')->all());
        });
    }
}
