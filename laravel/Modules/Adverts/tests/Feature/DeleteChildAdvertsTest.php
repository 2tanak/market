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

#[Group('delete_child_adverts')]
#[Group('adverts_rooms')]
#[Group('test_adverts')]
class DeleteChildAdvertsTest extends TestCase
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

            ChatTestSnapshot::restore($snapshot, 'delete_child_adverts_test:snapshot', 'delete-child-adverts-test-unused-%');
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
    public function test_01_delete_child_listing_and_related_rooms_from_modal(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            [$roomTypeId1, $roomTypeId2] = $this->getRoomTypeIds();

            $parent = Listing::create([
                'user_id' => $user->id,
                'ads_category_id' => 3,
                'title' => 'Родительское объявление для удаления дочки ' . uniqid(),
                'description' => 'Описание родителя',
                'price' => 80000,
                'status' => 'active',
            ]);

            // Дочернее объявление 1 — с 2 комнатами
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

            // Дочернее объявление 2 — без комнат (проверяем, что остаётся нетронутым, а затем тоже чисто удаляется)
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

            // На странице редактирования оба дочерних переданы в форму (модалка «Сохранённые типы»)
            $this->actingAs($user)
                ->get(route('adverts.edit', $parent))
                ->assertOk()
                ->assertSee(trim(json_encode('Дочерний дом 1'), '"'), false)
                ->assertSee(trim(json_encode('Дочерний коттедж 2'), '"'), false);

            // 1. Кликаем «Удалить» на первом дочернем (с 2 комнатами) → штатный DELETE /admin/nedvijimost/{child1}
            $this->actingAs($user)
                ->deleteJson(route('nedvijimost.destroy', $child1))
                ->assertOk()
                ->assertJson([
                    'status' => 'deleted',
                    'id' => $child1->id,
                ]);

            // Первое дочернее и обе его комнаты удалены из БД
            $this->assertDatabaseMissing('listings', ['id' => $child1->id]);
            $this->assertDatabaseMissing('listing_rooms', ['id' => $room1->id]);
            $this->assertDatabaseMissing('listing_rooms', ['id' => $room2->id]);
            $this->assertSame(0, DB::table('listing_rooms')->where('listing_id', $child1->id)->count());

            // Родитель и второе дочернее остались в БД
            $this->assertDatabaseHas('listings', ['id' => $parent->id]);
            $this->assertDatabaseHas('listings', ['id' => $child2->id]);

            // 2. Удаляем второе дочернее (у которого нет комнат) через тот же DELETE /admin/nedvijimost/{child2}
            $this->actingAs($user)
                ->deleteJson(route('nedvijimost.destroy', $child2))
                ->assertOk()
                ->assertJson([
                    'status' => 'deleted',
                    'id' => $child2->id,
                ]);

            $this->assertDatabaseMissing('listings', ['id' => $child2->id]);
            $this->assertDatabaseHas('listings', ['id' => $parent->id]);
        });
    }
}
