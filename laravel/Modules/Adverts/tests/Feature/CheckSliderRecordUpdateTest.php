<?php

namespace Modules\Adverts\Tests\Feature;

use App\Services\Slider\Slider;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Adverts\Model\Category\Model as Category;
use Modules\Adverts\Model\Listing\Model as Listing;
use Modules\Auth\Model\Users\Model as User;
use Modules\Chat\Tests\Support\ChatTestSnapshot;
use Modules\Entity\Model\File\Model as FileModel;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('check_slider')]
class CheckSliderRecordUpdateTest extends TestCase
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

    private function makeTestImage(string $filename = 'slider_photo.jpg'): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'check_slider_') . '.jpg';
        $img = imagecreatetruecolor(800, 600);

        for ($i = 0; $i < 40; $i++) {
            $color = imagecolorallocate($img, ($i * 43) % 255, ($i * 71) % 255, ($i * 107) % 255);
            imagefilledrectangle($img, $i * 20, 0, ($i + 1) * 20, 600, $color);
        }

        imagejpeg($img, $tmpPath, 90);
        imagedestroy($img);

        $this->tempFiles[] = $tmpPath;

        return new UploadedFile($tmpPath, $filename, 'image/jpeg', null, true);
    }

    private function withDatabaseAndFilesRollback(callable $callback): void
    {
        $snapshot = ChatTestSnapshot::capture();
        $maxFileIdBefore = (int) DB::table('files')->max('id');
        $maxListingIdBefore = (int) DB::table('listings')->max('id');
        $maxCategoryIdBefore = (int) DB::table('ads_categories')->max('id');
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

            $publicFilesAfter = Storage::disk('public')->allFiles('uploads');
            $orphanPublic = array_diff($publicFilesAfter, $publicFilesBefore);
            if (! empty($orphanPublic)) {
                Storage::disk('public')->delete(array_values($orphanPublic));
            }

            $localTempAfter = Storage::disk('local')->allFiles('temp/sliders');
            $orphanLocal = array_diff($localTempAfter, $localTempBefore);
            if (! empty($orphanLocal)) {
                Storage::disk('local')->delete(array_values($orphanLocal));
            }

            DB::table('files')->where('id', '>', $maxFileIdBefore)->delete();
            DB::table('listings')->where('id', '>', $maxListingIdBefore)->delete();
            DB::table('ads_categories')->where('id', '>', $maxCategoryIdBefore)->delete();

            DB::statement('ALTER TABLE files AUTO_INCREMENT = ' . ($maxFileIdBefore + 1));
            DB::statement('ALTER TABLE listings AUTO_INCREMENT = ' . ($maxListingIdBefore + 1));
            DB::statement('ALTER TABLE ads_categories AUTO_INCREMENT = ' . ($maxCategoryIdBefore + 1));

            foreach ($this->tempFiles as $tmpPath) {
                if (is_file($tmpPath)) {
                    @unlink($tmpPath);
                }
            }
            $this->tempFiles = [];

            ChatTestSnapshot::restore($snapshot, 'adverts_slider_update:snapshot', 'adverts-slider-update-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    #[Test]
    public function check_slider_record_update(): void
    {
        $this->withDatabaseAndFilesRollback(function (User $user): void {
            $category = Category::create([
                'name' => 'Тест категория слайдер ' . uniqid(),
                'slug' => 'test-slider-cat-' . uniqid(),
                'parent_id' => null,
            ]);

            $listing = Listing::create([
                'user_id' => $user->id,
                'ads_category_id' => $category->id,
                'title' => 'Исходное объявление слайдер ' . uniqid(),
                'description' => 'Исходное описание объявления',
                'price' => 40000,
                'status' => 'active',
            ]);

            // 1. AJAX-загрузка временного файла слайдера (как custom_slider.js)
            $this->resetSliderService();
            $uploadResponse = $this->actingAs($user)->post(route('admin.slider.image.upload'), [
                'file' => $this->makeTestImage('slider_update_1.jpg'),
            ]);

            $uploadResponse->assertOk();
            $uploadResponse->assertJson(['success' => true]);
            $tempFilename = $uploadResponse->json('filename');
            $this->assertNotEmpty($tempFilename);
            $this->assertTrue(Storage::disk('local')->exists($tempFilename));

            // 2. Обновление объявления с изменениями полей + новым файлом слайдера
            $updatedTitle = 'Обновлённое объявление со слайдером ' . uniqid();
            $this->resetSliderService();
            $updateResponse = $this->actingAs($user)->put(route('adverts.update', $listing), [
                'title' => $updatedTitle,
                'ads_category_id' => $category->id,
                'price' => 95000,
                'status' => 'active',
                'description' => 'Обновлённое описание со слайдером',
                'lang' => 'ru',
                'slider_images' => [$tempFilename],
            ]);

            $updateResponse->assertSessionHasNoErrors();
            $updateResponse->assertRedirect(route('adverts.edit', $listing) . '?lang=ru');

            // 3. Проверяем обновление записи в listings
            $listing->refresh();
            $this->assertSame($updatedTitle, $listing->title);
            $this->assertSame(95000, (int) $listing->price);
            $this->assertSame('Обновлённое описание со слайдером', $listing->description);

            // 4. Проверяем вставку изображения в таблицу files и наличие файлов в папке
            $sliderFile = FileModel::where('fileable_type', Listing::class)
                ->where('fileable_id', $listing->id)
                ->where('description', 'slider')
                ->first();

            $this->assertNotNull($sliderFile, 'Запись слайдера должна вставиться в таблицу files.');

            $disk = Storage::disk($sliderFile->disk ?: 'public');
            foreach (['original_path', 'large_path', 'medium_path', 'small_path'] as $versionField) {
                $path = $sliderFile->{$versionField};
                $this->assertNotEmpty($path, "Поле {$versionField} не должно быть пустым.");
                $this->assertTrue(
                    $disk->exists($path),
                    "Файл версии {$versionField} ({$path}) должен существовать на диске."
                );
                $this->assertGreaterThan(0, $disk->size($path));
            }
        });
    }
}
