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

#[Group('delete_room')]
#[Group('adverts_rooms')]
#[Group('test_adverts')]
class DeleteRoomTest extends TestCase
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

            ChatTestSnapshot::restore($snapshot, 'delete_room_test:snapshot', 'delete-room-test-unused-%');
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
    public function test_01_delete_single_room_without_deleting_child_listing(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            [$roomTypeId1, $roomTypeId2] = $this->getRoomTypeIds();

            $parent = Listing::create([
                'user_id' => $user->id,
                'ads_category_id' => 3,
                'title' => 'Родительское объявление для удаления комнаты ' . uniqid(),
                'description' => 'Описание родителя',
                'price' => 80000,
                'status' => 'active',
            ]);

            $child1 = $parent->children()->create([
                'user_id' => $user->id,
                'ads_category_id' => 3,
                'room_type_id' => $roomTypeId1,
                'title' => 'Дочерний дом 1',
                'description' => 'Описание дома 1',
                'price' => 30000,
                'status' => 'active',
                'sort_order' => 0,
            ]);

            $room1 = $child1->rooms()->create([
                'name' => 'Кухня',
                'num' => 1,
                'persons' => 2,
                'price' => 10000,
                'sort_order' => 0,
            ]);

            $room2 = $child1->rooms()->create([
                'name' => 'Спальня',
                'num' => 1,
                'persons' => 2,
                'price' => 15000,
                'sort_order' => 1,
            ]);

            $child2 = $parent->children()->create([
                'user_id' => $user->id,
                'ads_category_id' => 3,
                'room_type_id' => $roomTypeId2,
                'title' => 'Дочерний коттедж 2',
                'description' => 'Описание коттеджа 2',
                'price' => 45000,
                'status' => 'active',
                'sort_order' => 1,
            ]);

            $room3 = $child2->rooms()->create([
                'name' => 'Зал',
                'num' => 1,
                'persons' => 4,
                'price' => 20000,
                'sort_order' => 0,
            ]);

            // Комната на корневом (не дочернем) объявлении — не должна удаляться этим маршрутом
            $parentRoom = $parent->rooms()->create([
                'name' => 'Комната родителя',
                'num' => 1,
                'persons' => 2,
                'price' => 12000,
                'sort_order' => 0,
            ]);

            // На странице редактирования оба дочерних объявления присутствуют в форме
            $this->actingAs($user)
                ->get(route('adverts.edit', $parent))
                ->assertOk()
                ->assertSee(trim(json_encode('Дочерний дом 1'), '"'), false)
                ->assertSee(trim(json_encode('Дочерний коттедж 2'), '"'), false);

            // Удаляем только комнату «Кухня» у существующего дочернего объявления и проверяем SQL-лог
            DB::flushQueryLog();
            DB::enableQueryLog();

            try {
                $this->actingAs($user)
                    ->deleteJson(route('nedvijimost.rooms.destroy', $room1))
                    ->assertOk()
                    ->assertJson([
                        'status' => 'deleted',
                        'id' => $room1->id,
                    ]);

                $queries = array_column(DB::getQueryLog(), 'query');
            } finally {
                DB::disableQueryLog();
            }

            // Убеждаемся, что при удалении комнаты код не лезет в блок features (feature_listing / features)
            foreach ($queries as $sql) {
                $this->assertStringNotContainsString('feature_listing', $sql, 'Удаление комнаты не должно обращаться к feature_listing');
                $this->assertStringNotContainsString('`features`', $sql, 'Удаление комнаты не должно обращаться к таблице features');
            }

            // Удалённая комната исчезла из listing_rooms
            $this->assertDatabaseMissing('listing_rooms', ['id' => $room1->id]);

            // Само дочернее объявление и его вторая комната остались в БД
            $this->assertDatabaseHas('listings', ['id' => $child1->id]);
            $this->assertDatabaseHas('listing_rooms', ['id' => $room2->id, 'listing_id' => $child1->id]);
            $this->assertSame(1, $child1->rooms()->count());

            // Родитель, второе дочернее объявление и его комната не затронуты
            $this->assertDatabaseHas('listings', ['id' => $parent->id]);
            $this->assertDatabaseHas('listings', ['id' => $child2->id]);
            $this->assertDatabaseHas('listing_rooms', ['id' => $room3->id, 'listing_id' => $child2->id]);

            // Комнату у корневого (не дочернего) объявления удалить нельзя (404)
            $this->actingAs($user)
                ->deleteJson(route('nedvijimost.rooms.destroy', $parentRoom))
                ->assertNotFound();

            $this->assertDatabaseHas('listing_rooms', ['id' => $parentRoom->id]);
        });
    }
}
