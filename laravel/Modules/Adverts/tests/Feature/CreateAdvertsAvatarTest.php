<?php

namespace Modules\Adverts\Tests\Feature;

use App\Services\Avatar\Avatar;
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

class CreateAdvertsAvatarTest extends TestCase
{
    /** @var array<int, string> */
    private array $tempFiles = [];

    private function resetAvatarService(): void
    {
        $this->app->forgetInstance('avatar.service');
        Avatar::clearResolvedInstance('avatar.service');
    }

    private function getAdminUser(): User
    {
        return User::where('blocked', 0)->first() ?? User::firstOrFail();
    }

    /**
     * Генерирует валидный JPEG 16:9 (>= 5 КБ), имитирующий кроп из avatar_scopper.js.
     */
    private function makeCroppedImage(string $filename = 'cropped_image.jpg'): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'create_avatar_') . '.jpg';
        $img = imagecreatetruecolor(1200, 675);

        for ($i = 0; $i < 60; $i++) {
            $color = imagecolorallocate($img, ($i * 41) % 255, ($i * 67) % 255, ($i * 97) % 255);
            imagefilledrectangle($img, $i * 20, 0, ($i + 1) * 20, 675, $color);
        }

        imagejpeg($img, $tmpPath, 90);
        imagedestroy($img);

        $this->tempFiles[] = $tmpPath;

        return new UploadedFile($tmpPath, $filename, 'image/jpeg', null, true);
    }

    private function createTestCategory(): Category
    {
        return Category::create([
            'name' => 'Тест категория create_avatar ' . uniqid(),
            'slug' => 'test-create-avatar-cat-' . uniqid(),
            'parent_id' => null,
        ]);
    }

    private function withDatabaseAndFilesRollback(callable $callback): void
    {
        $snapshot = ChatTestSnapshot::capture();
        $maxFileIdBefore = (int) DB::table('files')->max('id');
        $maxListingIdBefore = (int) DB::table('listings')->max('id');
        $maxCategoryIdBefore = (int) DB::table('ads_categories')->max('id');
        $publicFilesBefore = Storage::disk('public')->allFiles('uploads');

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
            $orphanFiles = array_diff($publicFilesAfter, $publicFilesBefore);
            if (! empty($orphanFiles)) {
                Storage::disk('public')->delete(array_values($orphanFiles));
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

            ChatTestSnapshot::restore($snapshot, 'adverts_create_avatar:snapshot', 'adverts-create-avatar-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    /**
     * 1. Обрезка изображения: при создании объявления вставляются и объявление, и картинка в БД.
     */
    #[Test]
    #[Group('check_avatar')]
    public function cropped_avatar_and_listing_are_saved_in_database_on_create(): void
    {
        $this->withDatabaseAndFilesRollback(function (User $user): void {
            $category = $this->createTestCategory();
            $uniqueTitle = 'Созданное объявление с аватаром ' . uniqid();

            $this->resetAvatarService();

            $response = $this->actingAs($user)->post(route('adverts.store'), [
                'title' => $uniqueTitle,
                'ads_category_id' => $category->id,
                'price' => 85000,
                'status' => 'active',
                'description' => 'Новое объявление с обрезанным аватаром',
                'image' => $this->makeCroppedImage('cropped_create.jpg'),
            ]);

            $response->assertSessionHasNoErrors();
            $response->assertRedirect(route('adverts.index'));

            $listing = Listing::where('title', $uniqueTitle)->first();
            $this->assertNotNull($listing, 'Объявление должно вставиться в таблицу listings.');
            $this->assertSame(85000, (int) $listing->price);

            $avatar = FileModel::where('fileable_type', Listing::class)
                ->where('fileable_id', $listing->id)
                ->where('description', 'avatar')
                ->first();

            $this->assertNotNull($avatar, 'Изображение должно вставиться в таблицу files.');
            $this->assertSame('cropped_create', $avatar->original_name);
        });
    }

    /**
     * 2. Все версии картинки создались в папке хранилища.
     */
    #[Test]
    #[Group('check_avatar')]
    public function all_avatar_image_versions_are_created_in_storage_folder(): void
    {
        $this->withDatabaseAndFilesRollback(function (User $user): void {
            $category = $this->createTestCategory();
            $uniqueTitle = 'Объявление проверка версий ' . uniqid();

            $this->resetAvatarService();

            $response = $this->actingAs($user)->post(route('adverts.store'), [
                'title' => $uniqueTitle,
                'ads_category_id' => $category->id,
                'price' => 60000,
                'status' => 'active',
                'description' => 'Проверка всех версий картинки при создании',
                'image' => $this->makeCroppedImage('cropped_create_versions.jpg'),
            ]);

            $response->assertSessionHasNoErrors();
            $response->assertRedirect(route('adverts.index'));

            $listing = Listing::where('title', $uniqueTitle)->firstOrFail();

            $avatar = FileModel::where('fileable_type', Listing::class)
                ->where('fileable_id', $listing->id)
                ->where('description', 'avatar')
                ->first();

            $this->assertNotNull($avatar);

            $disk = Storage::disk($avatar->disk);
            foreach (['original_path', 'large_path', 'medium_path', 'small_path'] as $versionField) {
                $path = $avatar->{$versionField};
                $this->assertNotEmpty($path, "Поле {$versionField} не должно быть пустым.");
                $this->assertTrue(
                    $disk->exists($path),
                    "Файл версии {$versionField} ({$path}) должен существовать в папке."
                );
                $this->assertGreaterThan(0, $disk->size($path));
            }
        });
    }
}
