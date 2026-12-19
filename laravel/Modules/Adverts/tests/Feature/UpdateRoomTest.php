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

#[Group('update_room')]
#[Group('adverts_rooms')]
#[Group('test_adverts')]
class UpdateRoomTest extends TestCase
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

            ChatTestSnapshot::restore($snapshot, 'update_room_test:snapshot', 'update-room-test-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    private function getRoomTypeId(): int
    {
        return (int) (RoomType::orderBy('id')->value('id')
            ?? RoomType::create(['name' => 'Тест тип', 'slug' => 'test-type-' . uniqid(), 'sort_order' => 99])->id);
    }

    #[Test]
    public function test_01_update_room_fields_inside_child_listing(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            $roomTypeId = $this->getRoomTypeId();

            $parent = Listing::create([
                'user_id' => $user->id,
                'ads_category_id' => 3,
                'title' => 'Родительское объявление ' . uniqid(),
                'description' => 'Описание родителя',
                'price' => 75000,
                'status' => 'active',
            ]);

            $child = $parent->children()->create([
                'user_id' => $user->id,
                'ads_category_id' => 3,
                'room_type_id' => $roomTypeId,
                'title' => 'Дочерний дом 1',
                'description' => 'Описание дочернего дома 1',
                'price' => 30000,
                'status' => 'active',
                'sort_order' => 0,
            ]);

            $room1 = $child->rooms()->create([
                'name' => 'Кухня',
                'num' => 1,
                'persons' => 2,
                'price' => 10000,
                'sort_order' => 0,
            ]);

            $room2 = $child->rooms()->create([
                'name' => 'Спальня',
                'num' => 1,
                'persons' => 2,
                'price' => 15000,
                'sort_order' => 1,
            ]);

            // Меняем только данные в первой комнате (дочернее объявление и вторая комната без изменений)
            $this->actingAs($user)
                ->put(route('adverts.update', $parent), [
                    'title' => $parent->title,
                    'ads_category_id' => 3,
                    'price' => 75000,
                    'status' => 'active',
                    'description' => $parent->description,
                    'lang' => 'ru',
                    'property_types' => [
                        [
                            'id' => $child->id,
                            'room_type_id' => $roomTypeId,
                            'title' => 'Дочерний дом 1',
                            'description' => 'Описание дочернего дома 1',
                            'price' => 30000,
                            'rooms' => [
                                [
                                    'id' => $room1->id,
                                    'name' => 'Кухня-гостиная VIP',
                                    'num' => 2,
                                    'persons' => 5,
                                    'price' => 18500,
                                ],
                                [
                                    'id' => $room2->id,
                                    'name' => 'Спальня',
                                    'num' => 1,
                                    'persons' => 2,
                                    'price' => 15000,
                                ],
                            ],
                        ],
                    ],
                ])
                ->assertRedirect(route('adverts.edit', $parent) . '?lang=ru')
                ->assertSessionHasNoErrors();

            // Дочернее объявление осталось с прежними данными и без дублей
            $this->assertSame(1, $parent->children()->count());
            $child->refresh();
            $this->assertSame('Дочерний дом 1', $child->title);
            $this->assertSame('Описание дочернего дома 1', $child->description);
            $this->assertSame(30000, (int) $child->price);

            // Первая комната обновилась по тому же id, дублей нет
            $this->assertSame(2, $child->rooms()->count());
            $room1->refresh();
            $this->assertSame($child->id, (int) $room1->listing_id);
            $this->assertSame('Кухня-гостиная VIP', $room1->name);
            $this->assertSame(2, (int) $room1->num);
            $this->assertSame(5, (int) $room1->persons);
            $this->assertSame(18500, (int) $room1->price);

            // Вторая комната не изменилась
            $room2->refresh();
            $this->assertSame('Спальня', $room2->name);
            $this->assertSame(1, (int) $room2->num);
            $this->assertSame(2, (int) $room2->persons);
            $this->assertSame(15000, (int) $room2->price);
        });
    }
}
