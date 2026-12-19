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

#[Group('create_child_advert_clider')]
#[Group('check_child_clider')]
class CreateChildAdvertSliderTest extends TestCase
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
        $tmpPath = tempnam(sys_get_temp_dir(), 'create_child_slider_') . '.jpg';
        $img = imagecreatetruecolor(600, 450);

        for ($i = 0; $i < 30; $i++) {
            $color = imagecolorallocate(
                $img,
                (($i + $colorSeed) * 41) % 255,
                (($i + $colorSeed) * 71) % 255,
                (($i + $colorSeed) * 101) % 255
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

            ChatTestSnapshot::restore($snapshot, 'create_child_advert_clider:snapshot', 'create-child-advert-clider-unused-%');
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
    public function test_01_create_new_parent_and_children_with_slider_images(): void
    {
        $this->withDatabaseAndFilesRollback(function (User $user): void {
            [$roomTypeId1, $roomTypeId2] = $this->getRoomTypeIds();
            $parentTitle = 'Новое родительское со слайдером дочек ' . uniqid();

            // Загружаем временные картинки до создания родителя в БД
            $parentTempImage = $this->uploadTempSliderImage($user, 'new_parent.jpg', 1);
            $child1TempImages = [
                $this->uploadTempSliderImage($user, 'new_child1_1.jpg', 10),
                $this->uploadTempSliderImage($user, 'new_child1_2.jpg', 20),
            ];
            $child2TempImages = [
                $this->uploadTempSliderImage($user, 'new_child2_1.jpg', 30),
                $this->uploadTempSliderImage($user, 'new_child2_2.jpg', 40),
            ];

            $this->resetSliderService();

            $this->actingAs($user)
                ->post(route('adverts.store'), [
                    'title' => $parentTitle,
                    'ads_category_id' => 3,
                    'price' => 120000,
                    'status' => 'active',
                    'description' => 'Новое родительское объявление',
                    'slider_images' => [$parentTempImage],
                    'property_types' => [
                        [
                            'room_type_id' => $roomTypeId1,
                            'title' => 'Новый дочерний дом 1',
                            'description' => 'Описание нового дома 1',
                            'price' => 35000,
                            'slider_images' => $child1TempImages,
                            'rooms' => [
                                ['name' => 'Кухня', 'num' => 1, 'persons' => 2, 'price' => 12000],
                            ],
                        ],
                        [
                            'room_type_id' => $roomTypeId2,
                            'title' => 'Новый дочерний коттедж 2',
                            'description' => 'Описание нового коттеджа 2',
                            'price' => 55000,
                            'slider_images' => $child2TempImages,
                            'rooms' => [
                                ['name' => 'Спальня', 'num' => 1, 'persons' => 3, 'price' => 20000],
                            ],
                        ],
                    ],
                ])
                ->assertRedirect(route('adverts.index'))
                ->assertSessionHasNoErrors();

            $parent = Listing::where('title', $parentTitle)->firstOrFail();
            $children = $parent->children()->with('rooms')->get();

            $this->assertNull($parent->parent_id);
            $this->assertCount(2, $children);
            $child1 = $children[0];
            $child2 = $children[1];

            $this->assertCount(1, $child1->rooms);
            $this->assertCount(1, $child2->rooms);

            // Проверяем записи в files: 1 у родителя, по 2 у каждого дочернего
            $parentFiles = FileModel::where('fileable_type', Listing::class)->where('fileable_id', $parent->id)->where('description', 'slider')->orderBy('id')->get();
            $child1Files = FileModel::where('fileable_type', Listing::class)->where('fileable_id', $child1->id)->where('description', 'slider')->orderBy('id')->get();
            $child2Files = FileModel::where('fileable_type', Listing::class)->where('fileable_id', $child2->id)->where('description', 'slider')->orderBy('id')->get();

            $this->assertCount(1, $parentFiles);
            $this->assertCount(2, $child1Files);
            $this->assertCount(2, $child2Files);

            // Картинки не перемешались между родителем и дочерними
            $parentIds = $parentFiles->pluck('id')->all();
            $child1Ids = $child1Files->pluck('id')->all();
            $child2Ids = $child2Files->pluck('id')->all();

            $this->assertSame([], array_intersect($parentIds, $child1Ids));
            $this->assertSame([], array_intersect($parentIds, $child2Ids));
            $this->assertSame([], array_intersect($child1Ids, $child2Ids));
            $this->assertCount(5, array_unique(array_merge($parentIds, $child1Ids, $child2Ids)));

            $allFiles = $parentFiles->merge($child1Files)->merge($child2Files);
            foreach ($allFiles as $file) {
                $this->assertTrue(Storage::disk('public')->exists($file->large_path));
                $this->assertTrue(Storage::disk('public')->exists($file->small_path));
            }

            foreach (array_merge([$parentTempImage], $child1TempImages, $child2TempImages) as $tmpPath) {
                $this->assertFalse(Storage::disk('local')->exists($tmpPath));
            }
        });
    }
}
