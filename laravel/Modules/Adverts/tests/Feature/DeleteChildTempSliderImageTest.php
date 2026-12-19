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

#[Group('delete_child_temp_slider_image')]
#[Group('check_child_clider')]
class DeleteChildTempSliderImageTest extends TestCase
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
        $tmpPath = tempnam(sys_get_temp_dir(), 'del_temp_child_slider_') . '.jpg';
        $img = imagecreatetruecolor(600, 450);

        for ($i = 0; $i < 30; $i++) {
            $color = imagecolorallocate(
                $img,
                (($i + $colorSeed) * 47) % 255,
                (($i + $colorSeed) * 79) % 255,
                (($i + $colorSeed) * 107) % 255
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

            ChatTestSnapshot::restore($snapshot, 'delete_child_temp_slider:snapshot', 'delete-child-temp-slider-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    private function getRoomTypeId(): int
    {
        return (int) (RoomType::orderBy('id')->value('id')
            ?? RoomType::create(['name' => 'Тест тип', 'slug' => 'test-type-' . uniqid(), 'sort_order' => 99])->id);
    }

    #[Test]
    public function test_01_removed_temp_child_slider_image_is_not_saved_when_creating_new_parent(): void
    {
        $this->withDatabaseAndFilesRollback(function (User $user): void {
            $roomTypeId = $this->getRoomTypeId();
            $parentTitle = 'Новый родитель с удалённым временным фото дочки ' . uniqid();

            // Пользователь загрузил 1 фото для родителя и 3 фото для дочернего до сохранения
            $parentTemp = $this->uploadTempSliderImage($user, 'new_parent.jpg', 1);
            $childTemp1 = $this->uploadTempSliderImage($user, 'child_keep_1.jpg', 10);
            $childTempRemoved = $this->uploadTempSliderImage($user, 'child_removed_before_save.jpg', 20);
            $childTemp3 = $this->uploadTempSliderImage($user, 'child_keep_3.jpg', 30);

            // В модалке нажали крестик на 2-й временной картинке ($childTempRemoved) — она исключена из slider_images[]
            $this->resetSliderService();

            $this->actingAs($user)
                ->post(route('adverts.store'), [
                    'title' => $parentTitle,
                    'ads_category_id' => 3,
                    'price' => 90000,
                    'status' => 'active',
                    'description' => 'Новое объявление',
                    'slider_images' => [$parentTemp],
                    'property_types' => [
                        [
                            'room_type_id' => $roomTypeId,
                            'title' => 'Новый дочерний дом',
                            'description' => 'Описание нового дома',
                            'price' => 30000,
                            'slider_images' => [$childTemp1, $childTemp3],
                            'rooms' => [
                                ['name' => 'Кухня', 'num' => 1, 'persons' => 2, 'price' => 10000],
                            ],
                        ],
                    ],
                ])
                ->assertRedirect(route('adverts.index'))
                ->assertSessionHasNoErrors();

            $parent = Listing::where('title', $parentTitle)->firstOrFail();
            $child = $parent->children()->firstOrFail();

            // У родителя 1 фото, у дочернего — ровно 2 (удалённое крестиком 3-е фото не попало в files)
            $parentFiles = FileModel::where('fileable_type', Listing::class)->where('fileable_id', $parent->id)->where('description', 'slider')->get();
            $childFiles = FileModel::where('fileable_type', Listing::class)->where('fileable_id', $child->id)->where('description', 'slider')->get();

            $this->assertCount(1, $parentFiles);
            $this->assertCount(2, $childFiles, 'У дочернего должно сохраниться ровно 2 фото (без удалённой временной картинки)');

            foreach ($parentFiles->merge($childFiles) as $file) {
                $this->assertTrue(Storage::disk('public')->exists($file->large_path));
                $this->assertTrue(Storage::disk('public')->exists($file->small_path));
            }

            // Перенесённые временные файлы удалены из local/temp/sliders
            $this->assertFalse(Storage::disk('local')->exists($parentTemp));
            $this->assertFalse(Storage::disk('local')->exists($childTemp1));
            $this->assertFalse(Storage::disk('local')->exists($childTemp3));
            // Неотправленная (удалённая крестиком) картинка не была перенесена в public
            $this->assertTrue(Storage::disk('local')->exists($childTempRemoved));
        });
    }
}
