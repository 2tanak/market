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
class CheckDeleteListingSliderTest extends TestCase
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

    private function makeTestImage(string $filename = 'slider_listing_delete.jpg'): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'check_del_listing_slider_') . '.jpg';
        $img = imagecreatetruecolor(800, 600);

        for ($i = 0; $i < 40; $i++) {
            $color = imagecolorallocate($img, ($i * 47) % 255, ($i * 79) % 255, ($i * 113) % 255);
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

            ChatTestSnapshot::restore($snapshot, 'adverts_del_listing_slider:snapshot', 'adverts-del-listing-slider-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    #[Test]
    public function check_delete_listing_slider(): void
    {
        $this->withDatabaseAndFilesRollback(function (User $user): void {
            $category = Category::create([
                'name' => 'Тест категория delete listing slider ' . uniqid(),
                'slug' => 'test-delete-listing-slider-cat-' . uniqid(),
                'parent_id' => null,
            ]);

            // 1. Загружаем 2 фото и создаём объявление со слайдером
            $this->resetSliderService();
            $upload1 = $this->actingAs($user)->post(route('admin.slider.image.upload'), [
                'file' => $this->makeTestImage('delete_listing_1.jpg'),
            ])->assertOk();

            $this->resetSliderService();
            $upload2 = $this->actingAs($user)->post(route('admin.slider.image.upload'), [
                'file' => $this->makeTestImage('delete_listing_2.jpg'),
            ])->assertOk();

            $uniqueTitle = 'Объявление на удаление со слайдером ' . uniqid();
            $this->resetSliderService();
            $this->actingAs($user)->post(route('adverts.store'), [
                'title' => $uniqueTitle,
                'ads_category_id' => $category->id,
                'price' => 65000,
                'status' => 'active',
                'description' => 'Объявление с двумя фото слайдера для удаления',
                'slider_images' => [$upload1->json('filename'), $upload2->json('filename')],
            ])->assertSessionHasNoErrors()
                ->assertRedirect(route('adverts.index'));

            $listing = Listing::where('title', $uniqueTitle)->firstOrFail();

            $files = FileModel::where('fileable_type', Listing::class)
                ->where('fileable_id', $listing->id)
                ->where('description', 'slider')
                ->get();

            $this->assertCount(2, $files);

            $publicDisk = Storage::disk('public');
            foreach ($files as $file) {
                $this->assertTrue($publicDisk->exists($file->large_path));
                $this->assertTrue($publicDisk->exists($file->small_path));
            }

            // 2. Удаляем всё объявление
            $this->resetSliderService();
            $this->actingAs($user)
                ->delete(route('adverts.destroy', $listing))
                ->assertRedirect(route('adverts.index'));

            // 3. Проверяем удаление самого объявления, всех записей из files и всех файлов с диска
            $this->assertDatabaseMissing('listings', ['id' => $listing->id]);

            foreach ($files as $file) {
                $this->assertDatabaseMissing('files', ['id' => $file->id]);
                $this->assertFalse($publicDisk->exists($file->original_path));
                $this->assertFalse($publicDisk->exists($file->large_path));
                $this->assertFalse($publicDisk->exists($file->medium_path));
                $this->assertFalse($publicDisk->exists($file->small_path));
            }
        });
    }
}
