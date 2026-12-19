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

#[Group('check_update_child_two_adverts_slider')]
#[Group('check_child_clider')]
class CheckUpdateChildTwoAdvertsSliderTest extends TestCase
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
        $tmpPath = tempnam(sys_get_temp_dir(), 'child_two_slider_') . '.jpg';
        $img = imagecreatetruecolor(600, 450);

        for ($i = 0; $i < 30; $i++) {
            $color = imagecolorallocate(
                $img,
                (($i + $colorSeed) * 31) % 255,
                (($i + $colorSeed) * 59) % 255,
                (($i + $colorSeed) * 89) % 255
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

        $tempPath = (string) $response->json('filename');
        $this->assertNotEmpty($tempPath);
        $this->assertTrue(Storage::disk('local')->exists($tempPath));

        return $tempPath;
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

            ChatTestSnapshot::restore($snapshot, 'check_update_child_two_slider:snapshot', 'check-update-child-two-slider-unused-%');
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
    public function test_01_update_two_children_with_slider_images_without_mixing(): void
    {
        $this->withDatabaseAndFilesRollback(function (User $user): void {
            [$roomTypeId1, $roomTypeId2] = $this->getRoomTypeIds();

            $parent = Listing::create([
                'user_id' => $user->id,
                'ads_category_id' => 3,
                'title' => 'Родитель с двумя дочками и слайдером ' . uniqid(),
                'description' => 'Описание родителя',
                'price' => 100000,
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
                'name' => 'Кухня 1',
                'num' => 1,
                'persons' => 2,
                'price' => 10000,
                'sort_order' => 0,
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

            $room2 = $child2->rooms()->create([
                'name' => 'Спальня 2',
                'num' => 1,
                'persons' => 3,
                'price' => 18000,
                'sort_order' => 0,
            ]);

            // Шаг 1: 1 фото родителю, 2 фото первому дочернему, 3 фото второму дочернему
            $parentTempImage = $this->uploadTempSliderImage($user, 'parent_photo.jpg', 1);
            $child1TempImages = [
                $this->uploadTempSliderImage($user, 'child1_photo_1.jpg', 10),
                $this->uploadTempSliderImage($user, 'child1_photo_2.jpg', 20),
            ];
            $child2TempImages = [
                $this->uploadTempSliderImage($user, 'child2_photo_1.jpg', 30),
                $this->uploadTempSliderImage($user, 'child2_photo_2.jpg', 40),
                $this->uploadTempSliderImage($user, 'child2_photo_3.jpg', 50),
            ];

            // Шаг 2: отправляем PUT на обновление родителя + обоих дочерних со своими фото
            $this->resetSliderService();

            $this->actingAs($user)
                ->put(route('adverts.update', $parent), [
                    'title' => $parent->title,
                    'ads_category_id' => 3,
                    'price' => 100000,
                    'status' => 'active',
                    'description' => $parent->description,
                    'lang' => 'ru',
                    'slider_images' => [$parentTempImage],
                    'property_types' => [
                        [
                            'id' => $child1->id,
                            'room_type_id' => $roomTypeId1,
                            'title' => 'Дочерний дом 1',
                            'description' => 'Описание дома 1',
                            'price' => 30000,
                            'slider_images' => $child1TempImages,
                            'rooms' => [
                                ['id' => $room1->id, 'name' => 'Кухня 1', 'num' => 1, 'persons' => 2, 'price' => 10000],
                            ],
                        ],
                        [
                            'id' => $child2->id,
                            'room_type_id' => $roomTypeId2,
                            'title' => 'Дочерний коттедж 2',
                            'description' => 'Описание коттеджа 2',
                            'price' => 45000,
                            'slider_images' => $child2TempImages,
                            'rooms' => [
                                ['id' => $room2->id, 'name' => 'Спальня 2', 'num' => 1, 'persons' => 3, 'price' => 18000],
                            ],
                        ],
                    ],
                ])
                ->assertRedirect(route('adverts.edit', $parent) . '?lang=ru')
                ->assertSessionHasNoErrors();

            // Шаг 3: проверяем количество файлов в files у каждого объявления (1, 2 и 3)
            $parentFiles = FileModel::where('fileable_type', Listing::class)->where('fileable_id', $parent->id)->where('description', 'slider')->orderBy('id')->get();
            $child1Files = FileModel::where('fileable_type', Listing::class)->where('fileable_id', $child1->id)->where('description', 'slider')->orderBy('id')->get();
            $child2Files = FileModel::where('fileable_type', Listing::class)->where('fileable_id', $child2->id)->where('description', 'slider')->orderBy('id')->get();

            $this->assertCount(1, $parentFiles, 'У родителя должно быть ровно 1 фото');
            $this->assertCount(2, $child1Files, 'У первого дочернего должно быть ровно 2 фото');
            $this->assertCount(3, $child2Files, 'У второго дочернего должно быть ровно 3 фото');

            // Проверяем, что ID и пути файлов не перемешались ни между родителем и дочками, ни между дочками
            $parentIds = $parentFiles->pluck('id')->all();
            $child1Ids = $child1Files->pluck('id')->all();
            $child2Ids = $child2Files->pluck('id')->all();

            $this->assertSame([], array_intersect($parentIds, $child1Ids));
            $this->assertSame([], array_intersect($parentIds, $child2Ids));
            $this->assertSame([], array_intersect($child1Ids, $child2Ids));
            $this->assertCount(6, array_unique(array_merge($parentIds, $child1Ids, $child2Ids)));

            $allFiles = $parentFiles->merge($child1Files)->merge($child2Files);
            $this->assertCount(6, array_unique($allFiles->pluck('large_path')->all()));

            foreach ($allFiles as $file) {
                $this->assertTrue(Storage::disk('public')->exists($file->large_path));
                $this->assertTrue(Storage::disk('public')->exists($file->small_path));
            }

            foreach (array_merge([$parentTempImage], $child1TempImages, $child2TempImages) as $tmpPath) {
                $this->assertFalse(Storage::disk('local')->exists($tmpPath));
            }

            // Шаг 4: повторный PUT с existing_slider_images подтверждает сохранность всех 6 фото у своих владельцев
            $this->resetSliderService();

            $this->actingAs($user)
                ->put(route('adverts.update', $parent), [
                    'title' => $parent->title,
                    'ads_category_id' => 3,
                    'price' => 105000,
                    'status' => 'active',
                    'description' => $parent->description,
                    'lang' => 'ru',
                    'existing_slider_images' => $parentIds,
                    'property_types' => [
                        [
                            'id' => $child1->id,
                            'room_type_id' => $roomTypeId1,
                            'title' => 'Дочерний дом 1 обновлён',
                            'description' => 'Новое описание дома 1',
                            'price' => 32000,
                            'existing_slider_images' => $child1Ids,
                            'rooms' => [
                                ['id' => $room1->id, 'name' => 'Кухня 1', 'num' => 1, 'persons' => 2, 'price' => 10000],
                            ],
                        ],
                        [
                            'id' => $child2->id,
                            'room_type_id' => $roomTypeId2,
                            'title' => 'Дочерний коттедж 2 обновлён',
                            'description' => 'Новое описание коттеджа 2',
                            'price' => 48000,
                            'existing_slider_images' => $child2Ids,
                            'rooms' => [
                                ['id' => $room2->id, 'name' => 'Спальня 2', 'num' => 1, 'persons' => 3, 'price' => 18000],
                            ],
                        ],
                    ],
                ])
                ->assertRedirect(route('adverts.edit', $parent) . '?lang=ru')
                ->assertSessionHasNoErrors();

            $this->assertSame($parentIds, FileModel::where('fileable_type', Listing::class)->where('fileable_id', $parent->id)->where('description', 'slider')->orderBy('id')->pluck('id')->all());
            $this->assertSame($child1Ids, FileModel::where('fileable_type', Listing::class)->where('fileable_id', $child1->id)->where('description', 'slider')->orderBy('id')->pluck('id')->all());
            $this->assertSame($child2Ids, FileModel::where('fileable_type', Listing::class)->where('fileable_id', $child2->id)->where('description', 'slider')->orderBy('id')->pluck('id')->all());
        });
    }
}
