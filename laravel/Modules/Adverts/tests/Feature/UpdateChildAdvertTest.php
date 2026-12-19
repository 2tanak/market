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

#[Group('update_child_advert')]
#[Group('adverts_rooms')]
#[Group('test_adverts')]
class UpdateChildAdvertTest extends TestCase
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

            ChatTestSnapshot::restore($snapshot, 'update_child_advert_test:snapshot', 'update-child-advert-test-unused-%');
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
    public function test_01_update_child_listing_fields_keeping_room_unchanged(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            [$roomTypeId1, $roomTypeId2] = $this->getRoomTypeIds();

            $parent = Listing::create([
                'user_id' => $user->id,
                'ads_category_id' => 3,
                'title' => 'Родительское объявление ' . uniqid(),
                'description' => 'Описание родителя',
                'price' => 70000,
                'status' => 'active',
            ]);

            $child = $parent->children()->create([
                'user_id' => $user->id,
                'ads_category_id' => 3,
                'room_type_id' => $roomTypeId1,
                'title' => 'Исходный дочерний дом',
                'description' => 'Исходное описание дочернего дома',
                'price' => 25000,
                'status' => 'active',
                'sort_order' => 0,
            ]);

            $room = $child->rooms()->create([
                'name' => 'Кухня',
                'num' => 1,
                'persons' => 2,
                'price' => 10000,
                'sort_order' => 0,
            ]);

            // Меняем только поля самого дочернего объявления (комната без изменений)
            $this->actingAs($user)
                ->put(route('adverts.update', $parent), [
                    'title' => $parent->title,
                    'ads_category_id' => 3,
                    'price' => 70000,
                    'status' => 'active',
                    'description' => $parent->description,
                    'lang' => 'ru',
                    'property_types' => [
                        [
                            'id' => $child->id,
                            'room_type_id' => $roomTypeId2,
                            'title' => 'Обновлённый коттедж VIP',
                            'description' => 'Новое подробное описание дочернего объявления',
                            'price' => 42000,
                            'rooms' => [
                                [
                                    'id' => $room->id,
                                    'name' => 'Кухня',
                                    'num' => 1,
                                    'persons' => 2,
                                    'price' => 10000,
                                ],
                            ],
                        ],
                    ],
                ])
                ->assertRedirect(route('adverts.edit', $parent) . '?lang=ru')
                ->assertSessionHasNoErrors();

            $this->assertSame(1, $parent->children()->count());

            $child->refresh();
            $this->assertSame($parent->id, (int) $child->parent_id);
            $this->assertSame($roomTypeId2, (int) $child->room_type_id);
            $this->assertSame('Обновлённый коттедж VIP', $child->title);
            $this->assertSame('Новое подробное описание дочернего объявления', $child->description);
            $this->assertSame(42000, (int) $child->price);

            // Комната осталась на месте без изменений и без дублей
            $this->assertSame(1, $child->rooms()->count());
            $room->refresh();
            $this->assertSame($child->id, (int) $room->listing_id);
            $this->assertSame('Кухня', $room->name);
            $this->assertSame(1, (int) $room->num);
            $this->assertSame(2, (int) $room->persons);
            $this->assertSame(10000, (int) $room->price);
        });
    }
}
