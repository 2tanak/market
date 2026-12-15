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
class CheckFilesSliderTest extends TestCase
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

    private function makeTestImage(string $filename = 'slider_files_check.jpg'): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'check_files_slider_') . '.jpg';
        $img = imagecreatetruecolor(800, 600);

        for ($i = 0; $i < 40; $i++) {
            $color = imagecolorallocate($img, ($i * 29) % 255, ($i * 61) % 255, ($i * 97) % 255);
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

            ChatTestSnapshot::restore($snapshot, 'adverts_files_slider:snapshot', 'adverts-files-slider-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    #[Test]
    public function check_files_slider(): void
    {
        $this->withDatabaseAndFilesRollback(function (User $user): void {
            $category = Category::create([
                'name' => 'Тест категория files слайдер ' . uniqid(),
                'slug' => 'test-files-slider-cat-' . uniqid(),
                'parent_id' => null,
            ]);

            $listing = Listing::create([
                'user_id' => $user->id,
                'ads_category_id' => $category->id,
                'title' => 'Объявление проверка файлов слайдера ' . uniqid(),
                'description' => 'Исходное описание',
                'price' => 30000,
                'status' => 'active',
            ]);

            // 1. Загружаем временный файл слайдера
            $this->resetSliderService();
            $uploadResponse = $this->actingAs($user)->post(route('admin.slider.image.upload'), [
                'file' => $this->makeTestImage('slider_canvas.jpg'),
            ]);

            $uploadResponse->assertOk()->assertJson(['success' => true]);
            $tempFilename = $uploadResponse->json('filename');
            $baseName = pathinfo(basename($tempFilename), PATHINFO_FILENAME);

            // 2. Обновляем объявление с файлом слайдера
            $this->resetSliderService();
            $this->actingAs($user)->put(route('adverts.update', $listing), [
                'title' => $listing->title . ' обновлён',
                'ads_category_id' => $category->id,
                'price' => 35000,
                'status' => 'active',
                'description' => 'Обновлённое описание',
                'lang' => 'ru',
                'slider_images' => [$tempFilename],
            ])->assertSessionHasNoErrors()
                ->assertRedirect(route('adverts.edit', $listing) . '?lang=ru');

            // 3. Проверяем созданные файлы по коду SliderService::moveSliderImages()
            $expectedDir = 'uploads/' . date('Y/m') . '/slider';
            $expectedWebPath = "{$expectedDir}/{$baseName}_web.webp";
            $expectedMobilePath = "{$expectedDir}/{$baseName}_mobile.webp";

            $sliderFile = FileModel::where('fileable_type', Listing::class)
                ->where('fileable_id', $listing->id)
                ->where('description', 'slider')
                ->first();

            $this->assertNotNull($sliderFile);
            $this->assertSame('public', $sliderFile->disk);
            $this->assertSame('webp', $sliderFile->extension);
            $this->assertSame('image/webp', $sliderFile->mime_type);
            $this->assertSame($expectedWebPath, $sliderFile->original_path);
            $this->assertSame($expectedWebPath, $sliderFile->large_path);
            $this->assertSame($expectedWebPath, $sliderFile->medium_path);
            $this->assertSame($expectedMobilePath, $sliderFile->small_path);

            $publicDisk = Storage::disk('public');

            // Физически существуют обе WebP-версии в папке uploads/YYYY/MM/slider
            $this->assertTrue($publicDisk->exists($expectedWebPath), "Файл {$expectedWebPath} должен существовать.");
            $this->assertTrue($publicDisk->exists($expectedMobilePath), "Файл {$expectedMobilePath} должен существовать.");
            $this->assertSame($publicDisk->size($expectedWebPath), (int) $sliderFile->size);

            // Проверяем размеры холстов (web: 301x301, mobile: 150x150) и формат WebP
            $webInfo = getimagesize($publicDisk->path($expectedWebPath));
            $mobileInfo = getimagesize($publicDisk->path($expectedMobilePath));

            $this->assertNotFalse($webInfo);
            $this->assertSame(301, $webInfo[0]);
            $this->assertSame(301, $webInfo[1]);
            $this->assertSame(IMAGETYPE_WEBP, $webInfo[2]);

            $this->assertNotFalse($mobileInfo);
            $this->assertSame(150, $mobileInfo[0]);
            $this->assertSame(150, $mobileInfo[1]);
            $this->assertSame(IMAGETYPE_WEBP, $mobileInfo[2]);

            // Временный файл в local temp/sliders удалён после переноса
            $this->assertFalse(
                Storage::disk('local')->exists($tempFilename),
                "Временный файл {$tempFilename} должен быть удалён с диска local."
            );
        });
    }
}
