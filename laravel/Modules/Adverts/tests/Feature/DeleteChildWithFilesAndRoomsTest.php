<?php

namespace Modules\Adverts\Tests\Feature;

use App\Services\Slider\Slider;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Adverts\Model\Listing\Model as Listing;
use Modules\Adverts\Model\RoomType\Model as RoomType;
use Modules\Auth\Model\Users\Model as User;
use Modules\Chat\Tests\Support\ChatTestSnapshot;
use Modules\Entity\Model\File\Model as FileModel;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('delete_child_with_files_and_rooms')]
#[Group('check_child_clider')]
class DeleteChildWithFilesAndRoomsTest extends TestCase
{
    /** @var array<int, string> */
    private array $tempFiles = [];

    private function resetSliderService(): void
    {
        $this->app->forgetInstance('slider.service');
        Slider::clearResolvedInstance('slider.service');
    }

    private function getAdminUser(): User
    {
        return User::where('blocked', 0)->first() ?? User::firstOrFail();
    }

    private function makeTestImage(string $filename, int $colorSeed = 1): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'del_child_all_') . '.jpg';
        $img = imagecreatetruecolor(600, 450);

        for ($i = 0; $i < 30; $i++) {
            $color = imagecolorallocate(
                $img,
                (($i + $colorSeed) * 53) % 255,
                (($i + $colorSeed) * 83) % 255,
                (($i + $colorSeed) * 109) % 255
            );
            imagefilledrectangle($img, $i * 20, 0, ($i + 1) * 20, 450, $color);
        }

        imagejpeg($img, $tmpPath, 90);
        imagedestroy($img);

        $this->tempFiles[] = $tmpPath;

        return new UploadedFile($tmpPath, $filename, 'image/jpeg', null, true);
    }

    private function uploadTempSliderImage(User $user, string $filename, int $colorSeed): string
    {
        $this->resetSliderService();

        $response = $this->actingAs($user)
            ->post('/admin/slider/image-upload', [
                'file' => $this->makeTestImage($filename, $colorSeed),
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        return (string) $response->json('filename');
    }

    private function withDatabaseAndFilesRollback(callable $callback): void
    {
        $snapshot = ChatTestSnapshot::capture();
        $maxFileIdBefore = (int) DB::table('files')->max('id');
        $maxRoomIdBefore = (int) DB::table('listing_rooms')->max('id');
        $maxListingIdBefore = (int) DB::table('listings')->max('id');
        $maxRoomTypeIdBefore = (int) DB::table('room_types')->max('id');
        $publicFilesBefore = Storage::disk('public')->allFiles('uploads');
        $localTempBefore = Storage::disk('local')->allFiles('temp/sliders');

        try {
            $callback($this->getAdminUser());
        } finally {
            $createdFiles = DB::table('files')->where('id', '>', $maxFileIdBefore)->get();
            foreach ($createdFiles as $file) {
                $disk = $file->disk ?: 'public';
                $paths = array_unique(array_filter([
                    $file->original_path,
                    $file->large_path,
                    $file->medium_path,
                    $file->small_path,
                ]));
                if (! empty($paths)) {
                    Storage::disk($disk)->delete($paths);
                }
            }

            $orphanPublic = array_diff(Storage::disk('public')->allFiles('uploads'), $publicFilesBefore);
            if (! empty($orphanPublic)) {
                Storage::disk('public')->delete(array_values($orphanPublic));
            }

            $orphanLocal = array_diff(Storage::disk('local')->allFiles('temp/sliders'), $localTempBefore);
            if (! empty($orphanLocal)) {
                Storage::disk('local')->delete(array_values($orphanLocal));
            }

            DB::table('files')->where('id', '>', $maxFileIdBefore)->delete();
            DB::table('listing_rooms')->where('id', '>', $maxRoomIdBefore)->delete();
            DB::table('listings')->where('id', '>', $maxListingIdBefore)->delete();
            DB::table('room_types')->where('id', '>', $maxRoomTypeIdBefore)->delete();

            DB::statement('ALTER TABLE files AUTO_INCREMENT = ' . ($maxFileIdBefore + 1));
            DB::statement('ALTER TABLE listing_rooms AUTO_INCREMENT = ' . ($maxRoomIdBefore + 1));
            DB::statement('ALTER TABLE listings AUTO_INCREMENT = ' . ($maxListingIdBefore + 1));
            DB::statement('ALTER TABLE room_types AUTO_INCREMENT = ' . ($maxRoomTypeIdBefore + 1));

            foreach ($this->tempFiles as $tmpPath) {
                if (is_file($tmpPath)) {
                    @unlink($tmpPath);
                }
            }
            $this->tempFiles = [];

            ChatTestSnapshot::restore($snapshot, 'delete_child_with_files_rooms:snapshot', 'delete-child-with-files-rooms-unused-%');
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
    public function test_01_delete_child_removes_its_files_and_rooms_without_touching_parent_or_sibling(): void
    {
        $this->withDatabaseAndFilesRollback(function (User $user): void {
            [$roomTypeId1, $roomTypeId2] = $this->getRoomTypeIds();
            $parentTitle = 'Родитель для теста удаления дочки с файлами ' . uniqid();

            $parentTemp = $this->uploadTempSliderImage($user, 'parent.jpg', 1);
            $child1Temp1 = $this->uploadTempSliderImage($user, 'child1_1.jpg', 10);
            $child1Temp2 = $this->uploadTempSliderImage($user, 'child1_2.jpg', 20);
            $child2Temp1 = $this->uploadTempSliderImage($user, 'child2_1.jpg', 30);

            $this->resetSliderService();

            $this->actingAs($user)
                ->post(route('adverts.store'), [
                    'title' => $parentTitle,
                    'ads_category_id' => 3,
                    'price' => 100000,
                    'status' => 'active',
                    'description' => 'Описание родителя',
                    'slider_images' => [$parentTemp],
                    'property_types' => [
                        [
                            'room_type_id' => $roomTypeId1,
                            'title' => 'Дочерний дом 1',
                            'description' => 'Описание дома 1',
                            'price' => 30000,
                            'slider_images' => [$child1Temp1, $child1Temp2],
                            'rooms' => [
                                ['name' => 'Кухня', 'num' => 1, 'persons' => 2, 'price' => 10000],
                                ['name' => 'Спальня', 'num' => 1, 'persons' => 2, 'price' => 15000],
                            ],
                        ],
                        [
                            'room_type_id' => $roomTypeId2,
                            'title' => 'Дочерний коттедж 2',
                            'description' => 'Описание коттеджа 2',
                            'price' => 50000,
                            'slider_images' => [$child2Temp1],
                            'rooms' => [
                                ['name' => 'Зал', 'num' => 1, 'persons' => 4, 'price' => 20000],
                            ],
                        ],
                    ],
                ])
                ->assertRedirect(route('adverts.index'))
                ->assertSessionHasNoErrors();

            $parent = Listing::where('title', $parentTitle)->firstOrFail();
            $children = $parent->children()->with('rooms')->get();
            $child1 = $children[0];
            $child2 = $children[1];

            $parentFile = FileModel::where('fileable_type', Listing::class)->where('fileable_id', $parent->id)->firstOrFail();
            $child1Files = FileModel::where('fileable_type', Listing::class)->where('fileable_id', $child1->id)->get();
            $child2File = FileModel::where('fileable_type', Listing::class)->where('fileable_id', $child2->id)->firstOrFail();
            $child1RoomIds = $child1->rooms->pluck('id')->all();
            $child2RoomId = $child2->rooms[0]->id;

            $this->assertCount(2, $child1Files);
            $this->assertCount(2, $child1RoomIds);

            // Удаляем первое дочернее объявление
            $this->resetSliderService();
            $this->actingAs($user)
                ->deleteJson(route('nedvijimost.destroy', $child1))
                ->assertOk()
                ->assertJson(['status' => 'deleted', 'id' => $child1->id]);

            $publicDisk = Storage::disk('public');

            // 1. Первое дочернее, его файлы (в БД и на диске) и его комнаты удалены
            $this->assertDatabaseMissing('listings', ['id' => $child1->id]);
            foreach ($child1Files as $file) {
                $this->assertDatabaseMissing('files', ['id' => $file->id]);
                $this->assertFalse($publicDisk->exists($file->large_path));
                $this->assertFalse($publicDisk->exists($file->small_path));
            }
            foreach ($child1RoomIds as $roomId) {
                $this->assertDatabaseMissing('listing_rooms', ['id' => $roomId]);
            }

            // 2. Родитель, его фото и второе дочернее + его фото + его комната остались на месте
            $this->assertDatabaseHas('listings', ['id' => $parent->id]);
            $this->assertDatabaseHas('files', ['id' => $parentFile->id]);
            $this->assertTrue($publicDisk->exists($parentFile->large_path));

            $this->assertDatabaseHas('listings', ['id' => $child2->id]);
            $this->assertDatabaseHas('files', ['id' => $child2File->id]);
            $this->assertTrue($publicDisk->exists($child2File->large_path));
            $this->assertDatabaseHas('listing_rooms', ['id' => $child2RoomId]);
        });
    }
}
