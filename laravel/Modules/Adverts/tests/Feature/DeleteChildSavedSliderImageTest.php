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

#[Group('delete_child_saved_slider_image')]
#[Group('check_child_clider')]
class DeleteChildSavedSliderImageTest extends TestCase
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
        $tmpPath = tempnam(sys_get_temp_dir(), 'del_saved_child_slider_') . '.jpg';
        $img = imagecreatetruecolor(600, 450);

        for ($i = 0; $i < 30; $i++) {
            $color = imagecolorallocate(
                $img,
                (($i + $colorSeed) * 43) % 255,
                (($i + $colorSeed) * 73) % 255,
                (($i + $colorSeed) * 103) % 255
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

            ChatTestSnapshot::restore($snapshot, 'delete_child_saved_slider:snapshot', 'delete-child-saved-slider-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    private function getRoomTypeId(): int
    {
        return (int) (RoomType::orderBy('id')->value('id')
            ?? RoomType::create(['name' => 'Тест тип', 'slug' => 'test-type-' . uniqid(), 'sort_order' => 99])->id);
    }

    #[Test]
    public function test_01_delete_child_slider_image_on_existing_parent_listing(): void
    {
        $this->withDatabaseAndFilesRollback(function (User $user): void {
            $roomTypeId = $this->getRoomTypeId();

            $parent = Listing::create([
                'user_id' => $user->id,
                'ads_category_id' => 3,
                'title' => 'Существующий родитель для удаления фото дочки ' . uniqid(),
                'description' => 'Описание родителя',
                'price' => 80000,
                'status' => 'active',
            ]);

            $child = $parent->children()->create([
                'user_id' => $user->id,
                'ads_category_id' => 3,
                'room_type_id' => $roomTypeId,
                'title' => 'Дочерний дом с фото',
                'description' => 'Описание дочернего дома',
                'price' => 35000,
                'status' => 'active',
                'sort_order' => 0,
            ]);

            $room = $child->rooms()->create([
                'name' => 'Спальня',
                'num' => 1,
                'persons' => 2,
                'price' => 15000,
                'sort_order' => 0,
            ]);

            // Сохраняем 1 фото у родителя и 2 фото у дочернего
            $parentTemp = $this->uploadTempSliderImage($user, 'parent_keep.jpg', 1);
            $childTemp1 = $this->uploadTempSliderImage($user, 'child_delete_me.jpg', 10);
            $childTemp2 = $this->uploadTempSliderImage($user, 'child_keep_me.jpg', 20);

            $this->resetSliderService();

            $this->actingAs($user)
                ->put(route('adverts.update', $parent), [
                    'title' => $parent->title,
                    'ads_category_id' => 3,
                    'price' => 80000,
                    'status' => 'active',
                    'description' => $parent->description,
                    'lang' => 'ru',
                    'slider_images' => [$parentTemp],
                    'property_types' => [
                        [
                            'id' => $child->id,
                            'room_type_id' => $roomTypeId,
                            'title' => $child->title,
                            'description' => $child->description,
                            'price' => 35000,
                            'slider_images' => [$childTemp1, $childTemp2],
                            'rooms' => [
                                ['id' => $room->id, 'name' => 'Спальня', 'num' => 1, 'persons' => 2, 'price' => 15000],
                            ],
                        ],
                    ],
                ])
                ->assertRedirect(route('adverts.edit', $parent) . '?lang=ru')
                ->assertSessionHasNoErrors();

            $parentFile = FileModel::where('fileable_type', Listing::class)->where('fileable_id', $parent->id)->where('description', 'slider')->firstOrFail();
            $childFiles = FileModel::where('fileable_type', Listing::class)->where('fileable_id', $child->id)->where('description', 'slider')->orderBy('id')->get();
            $this->assertCount(2, $childFiles);

            $fileToDelete = $childFiles[0];
            $fileToKeep = $childFiles[1];

            // Клик по крестику удаления первой картинки дочернего → DELETE /admin/slider/image-delete/{id}
            $this->resetSliderService();

            $this->actingAs($user)
                ->deleteJson("/admin/slider/image-delete/{$fileToDelete->id}")
                ->assertOk()
                ->assertJson(['success' => true]);

            // Удалённое фото дочернего исчезло из БД и с диска public
            $this->assertDatabaseMissing('files', ['id' => $fileToDelete->id]);
            $this->assertFalse(Storage::disk('public')->exists($fileToDelete->large_path));
            $this->assertFalse(Storage::disk('public')->exists($fileToDelete->small_path));

            // Второе фото дочернего и фото родителя остались в БД и на диске public
            $this->assertDatabaseHas('files', ['id' => $fileToKeep->id, 'fileable_id' => $child->id]);
            $this->assertTrue(Storage::disk('public')->exists($fileToKeep->large_path));

            $this->assertDatabaseHas('files', ['id' => $parentFile->id, 'fileable_id' => $parent->id]);
            $this->assertTrue(Storage::disk('public')->exists($parentFile->large_path));

            // Родитель и дочернее объявление остались в БД
            $this->assertDatabaseHas('listings', ['id' => $parent->id]);
            $this->assertDatabaseHas('listings', ['id' => $child->id]);
        });
    }
}
