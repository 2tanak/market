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
class CheckDeleteSliderImageTest extends TestCase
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

    private function makeTestImage(string $filename = 'slider_delete.jpg'): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'check_del_slider_') . '.jpg';
        $img = imagecreatetruecolor(800, 600);

        for ($i = 0; $i < 40; $i++) {
            $color = imagecolorallocate($img, ($i * 53) % 255, ($i * 83) % 255, ($i * 127) % 255);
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

            ChatTestSnapshot::restore($snapshot, 'adverts_del_slider_img:snapshot', 'adverts-del-slider-img-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    #[Test]
    public function check_delete_slider_image(): void
    {
        $this->withDatabaseAndFilesRollback(function (User $user): void {
            $category = Category::create([
                'name' => 'Тест категория delete slider ' . uniqid(),
                'slug' => 'test-delete-slider-cat-' . uniqid(),
                'parent_id' => null,
            ]);

            $listing = Listing::create([
                'user_id' => $user->id,
                'ads_category_id' => $category->id,
                'title' => 'Объявление удаление фото слайдера ' . uniqid(),
                'description' => 'Описание объявления',
                'price' => 45000,
                'status' => 'active',
            ]);

            // 1. Загружаем 2 фото слайдера и сохраняем в существующем объявлении
            $this->resetSliderService();
            $upload1 = $this->actingAs($user)->post(route('admin.slider.image.upload'), [
                'file' => $this->makeTestImage('slider_one.jpg'),
            ])->assertOk();

            $this->resetSliderService();
            $upload2 = $this->actingAs($user)->post(route('admin.slider.image.upload'), [
                'file' => $this->makeTestImage('slider_two.jpg'),
            ])->assertOk();

            $this->resetSliderService();
            $this->actingAs($user)->put(route('adverts.update', $listing), [
                'title' => $listing->title,
                'ads_category_id' => $category->id,
                'price' => $listing->price,
                'status' => $listing->status,
                'description' => $listing->description,
                'lang' => 'ru',
                'slider_images' => [$upload1->json('filename'), $upload2->json('filename')],
            ])->assertSessionHasNoErrors()
                ->assertRedirect(route('adverts.edit', $listing) . '?lang=ru');

            $files = FileModel::where('fileable_type', Listing::class)
                ->where('fileable_id', $listing->id)
                ->where('description', 'slider')
                ->orderBy('id')
                ->get();

            $this->assertCount(2, $files);

            $firstFile = $files[0];
            $secondFile = $files[1];
            $publicDisk = Storage::disk('public');

            $this->assertTrue($publicDisk->exists($firstFile->large_path));
            $this->assertTrue($publicDisk->exists($firstFile->small_path));

            // 2. Удаляем первую картинку по кнопке «удалить» (DELETE /admin/slider/image-delete/{file})
            $this->resetSliderService();
            $deleteResponse = $this->actingAs($user)->deleteJson(
                route('admin.slider.image.delete', $firstFile)
            );

            $deleteResponse->assertOk();
            $deleteResponse->assertJson(['success' => true]);

            // 3. Первая картинка удалена из БД и из папки, вторая осталась нетронутой
            $this->assertDatabaseMissing('files', ['id' => $firstFile->id]);
            $this->assertFalse($publicDisk->exists($firstFile->original_path));
            $this->assertFalse($publicDisk->exists($firstFile->large_path));
            $this->assertFalse($publicDisk->exists($firstFile->medium_path));
            $this->assertFalse($publicDisk->exists($firstFile->small_path));

            $this->assertDatabaseHas('files', ['id' => $secondFile->id]);
            $this->assertTrue($publicDisk->exists($secondFile->large_path));
            $this->assertTrue($publicDisk->exists($secondFile->small_path));
        });
    }
}
