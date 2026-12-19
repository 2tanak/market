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

#[Group('update_child_adverts_slider')]
#[Group('check_child_clider')]
class UpdateChildAdvertsSliderTest extends TestCase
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
        $tmpPath = tempnam(sys_get_temp_dir(), 'child_slider_') . '.jpg';
        $img = imagecreatetruecolor(600, 450);

        for ($i = 0; $i < 30; $i++) {
            $color = imagecolorallocate(
                $img,
                (($i + $colorSeed) * 37) % 255,
                (($i + $colorSeed) * 67) % 255,
                (($i + $colorSeed) * 97) % 255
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
        $this->assertTrue(Storage::disk('local')->exists($tempPath), "Временный файл {$tempPath} должен существовать на диске local");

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

            ChatTestSnapshot::restore($snapshot, 'update_child_adverts_slider:snapshot', 'update-child-adverts-slider-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    private function getRoomTypeId(): int
    {
        return (int) (RoomType::orderBy('id')->value('id')
            ?? RoomType::create(['name' => 'Тест тип', 'slug' => 'test-type-' . uniqid(), 'sort_order' => 99])->id);
    }

    #[Test]
    public function test_01_update_child_listing_with_three_slider_images_isolated_from_parent(): void
    {
        $this->withDatabaseAndFilesRollback(function (User $user): void {
            $roomTypeId = $this->getRoomTypeId();

            $parent = Listing::create([
                'user_id' => $user->id,
                'ads_category_id' => 3,
                'title' => 'Родитель со слайдером ' . uniqid(),
                'description' => 'Описание родителя',
                'price' => 80000,
                'status' => 'active',
            ]);

            $child = $parent->children()->create([
                'user_id' => $user->id,
                'ads_category_id' => 3,
                'room_type_id' => $roomTypeId,
                'title' => 'Дочерний коттедж со слайдером',
                'description' => 'Описание дочернего коттеджа',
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

            // Шаг 1: загружаем 1 временную картинку для родителя и 3 временные картинки для дочернего объявления
            $parentTempImage = $this->uploadTempSliderImage($user, 'parent_photo.jpg', 1);
            $childTempImages = [
                $this->uploadTempSliderImage($user, 'child_photo_1.jpg', 10),
                $this->uploadTempSliderImage($user, 'child_photo_2.jpg', 20),
                $this->uploadTempSliderImage($user, 'child_photo_3.jpg', 30),
            ];

            // Шаг 2: отправляем на обновление родителя (1 фото) + дочернее (3 фото)
            $this->resetSliderService();

            $this->actingAs($user)
                ->put(route('adverts.update', $parent), [
                    'title' => $parent->title,
                    'ads_category_id' => 3,
                    'price' => 80000,
                    'status' => 'active',
                    'description' => $parent->description,
                    'lang' => 'ru',
                    'slider_images' => [$parentTempImage],
                    'property_types' => [
                        [
                            'id' => $child->id,
                            'room_type_id' => $roomTypeId,
                            'title' => 'Дочерний коттедж со слайдером',
                            'description' => 'Описание дочернего коттеджа',
                            'price' => 35000,
                            'slider_images' => $childTempImages,
                            'rooms' => [
                                [
                                    'id' => $room->id,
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

            // Шаг 3: проверяем записи в таблице files — у родителя 1 фото, у дочернего ровно 3 фото
            $parentFiles = FileModel::where('fileable_type', Listing::class)
                ->where('fileable_id', $parent->id)
                ->where('description', 'slider')
                ->orderBy('id')
                ->get();

            $childFiles = FileModel::where('fileable_type', Listing::class)
                ->where('fileable_id', $child->id)
                ->where('description', 'slider')
                ->orderBy('id')
                ->get();

            $this->assertCount(1, $parentFiles, 'У родительского объявления должно быть ровно 1 фото слайдера');
            $this->assertCount(3, $childFiles, 'У дочернего объявления должно создаться ровно 3 фото слайдера');

            // Проверяем, что файлы родителя и дочернего не перемешались (разные id и разные пути)
            $parentIds = $parentFiles->pluck('id')->all();
            $childIds = $childFiles->pluck('id')->all();
            $this->assertSame([], array_intersect($parentIds, $childIds));

            $parentPaths = $parentFiles->pluck('large_path')->all();
            $childPaths = $childFiles->pluck('large_path')->all();
            $this->assertSame([], array_intersect($parentPaths, $childPaths));

            // Все физические файлы созданы на диске public, а временные удалены из local
            foreach ($parentFiles->merge($childFiles) as $file) {
                $this->assertTrue(Storage::disk('public')->exists($file->large_path));
                $this->assertTrue(Storage::disk('public')->exists($file->small_path));
            }
            $this->assertFalse(Storage::disk('local')->exists($parentTempImage));
            foreach ($childTempImages as $tmpPath) {
                $this->assertFalse(Storage::disk('local')->exists($tmpPath));
            }

            // Шаг 4: повторное обновление с existing_slider_images подтверждает, что слушатель не стирает и не смешивает фото
            $this->resetSliderService();

            $this->actingAs($user)
                ->put(route('adverts.update', $parent), [
                    'title' => $parent->title,
                    'ads_category_id' => 3,
                    'price' => 82000,
                    'status' => 'active',
                    'description' => $parent->description,
                    'lang' => 'ru',
                    'existing_slider_images' => $parentIds,
                    'property_types' => [
                        [
                            'id' => $child->id,
                            'room_type_id' => $roomTypeId,
                            'title' => 'Дочерний коттедж обновлён',
                            'description' => 'Новое описание коттеджа',
                            'price' => 37000,
                            'existing_slider_images' => $childIds,
                            'rooms' => [
                                [
                                    'id' => $room->id,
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

            $this->assertSame(
                $parentIds,
                FileModel::where('fileable_type', Listing::class)->where('fileable_id', $parent->id)->where('description', 'slider')->orderBy('id')->pluck('id')->all()
            );
            $this->assertSame(
                $childIds,
                FileModel::where('fileable_type', Listing::class)->where('fileable_id', $child->id)->where('description', 'slider')->orderBy('id')->pluck('id')->all()
            );
        });
    }
}
