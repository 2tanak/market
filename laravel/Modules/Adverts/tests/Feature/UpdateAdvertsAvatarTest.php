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

class UpdateAdvertsAvatarTest extends TestCase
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
        $tmpPath = tempnam(sys_get_temp_dir(), 'update_avatar_') . '.jpg';
        $img = imagecreatetruecolor(1200, 675);

        for ($i = 0; $i < 60; $i++) {
            $color = imagecolorallocate($img, ($i * 37) % 255, ($i * 73) % 255, ($i * 113) % 255);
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
            'name' => 'Тест категория аватар ' . uniqid(),
            'slug' => 'test-avatar-cat-' . uniqid(),
            'parent_id' => null,
        ]);
    }

    private function createTestListing(User $user, Category $category): Listing
    {
        return Listing::create([
            'user_id' => $user->id,
            'ads_category_id' => $category->id,
            'title' => 'Тестовое объявление аватар ' . uniqid(),
            'description' => 'Описание тестового объявления',
            'price' => 50000,
            'status' => 'active',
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

            ChatTestSnapshot::restore($snapshot, 'adverts_update_avatar:snapshot', 'adverts-update-avatar-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    /**
     * 1. Обрезка изображения: при обновлении объявления сохраняются и объявление, и картинка в БД.
     */
    #[Test]
    #[Group('check_avatar')]
    public function cropped_avatar_and_listing_are_saved_in_database_on_update(): void
    {
        $this->withDatabaseAndFilesRollback(function (User $user): void {
            $category = $this->createTestCategory();
            $listing = $this->createTestListing($user, $category);
            $updatedTitle = 'Обновлённое объявление с аватаром ' . uniqid();

            $this->resetAvatarService();

            $response = $this->actingAs($user)->put(route('adverts.update', $listing), [
                'title' => $updatedTitle,
                'ads_category_id' => $category->id,
                'price' => 75000,
                'status' => 'active',
                'description' => 'Обновлённое описание с обрезанным аватаром',
                'lang' => 'ru',
                'image' => $this->makeCroppedImage('cropped_image.jpg'),
            ]);

            $response->assertSessionHasNoErrors();
            $response->assertRedirect(route('adverts.edit', $listing) . '?lang=ru');

            $listing->refresh();
            $this->assertSame($updatedTitle, $listing->title);
            $this->assertSame(75000, (int) $listing->price);

            $avatar = FileModel::where('fileable_type', Listing::class)
                ->where('fileable_id', $listing->id)
                ->where('description', 'avatar')
                ->first();

            $this->assertNotNull($avatar, 'Изображение должно сохраниться в таблице files.');
            $this->assertSame('cropped_image', $avatar->original_name);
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
            $listing = $this->createTestListing($user, $category);

            $this->resetAvatarService();

            $response = $this->actingAs($user)->put(route('adverts.update', $listing), [
                'title' => $listing->title,
                'ads_category_id' => $category->id,
                'price' => $listing->price,
                'status' => $listing->status,
                'description' => $listing->description,
                'lang' => 'ru',
                'image' => $this->makeCroppedImage('cropped_versions.jpg'),
            ]);

            $response->assertSessionHasNoErrors();
            $response->assertRedirect(route('adverts.edit', $listing) . '?lang=ru');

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

    /**
     * 3. При удалении/замене картинки старая картинка удаляется из базы и из папки.
     */
    #[Test]
    #[Group('check_avatar')]
    public function deleting_old_avatar_removes_it_from_database_and_folder(): void
    {
        $this->withDatabaseAndFilesRollback(function (User $user): void {
            $category = $this->createTestCategory();
            $listing = $this->createTestListing($user, $category);

            $this->resetAvatarService();
            $this->actingAs($user)->put(route('adverts.update', $listing), [
                'title' => $listing->title,
                'ads_category_id' => $category->id,
                'price' => $listing->price,
                'status' => $listing->status,
                'description' => $listing->description,
                'lang' => 'ru',
                'image' => $this->makeCroppedImage('cropped_first.jpg'),
            ])->assertRedirect(route('adverts.edit', $listing) . '?lang=ru');

            $oldAvatar = FileModel::where('fileable_type', Listing::class)
                ->where('fileable_id', $listing->id)
                ->where('description', 'avatar')
                ->first();

            $this->assertNotNull($oldAvatar);
            $oldDisk = Storage::disk($oldAvatar->disk);
            $this->assertTrue($oldDisk->exists($oldAvatar->original_path));

            $this->resetAvatarService();
            $this->actingAs($user)->put(route('adverts.update', $listing), [
                'title' => $listing->title,
                'ads_category_id' => $category->id,
                'price' => $listing->price,
                'status' => $listing->status,
                'description' => $listing->description,
                'lang' => 'ru',
                'image' => $this->makeCroppedImage('cropped_second.jpg'),
            ])->assertSessionHasNoErrors()
                ->assertRedirect(route('adverts.edit', $listing) . '?lang=ru');

            $this->assertDatabaseMissing('files', ['id' => $oldAvatar->id]);

            foreach (['original_path', 'large_path', 'medium_path', 'small_path'] as $versionField) {
                $this->assertFalse(
                    $oldDisk->exists($oldAvatar->{$versionField}),
                    "Старый файл {$versionField} ({$oldAvatar->{$versionField}}) должен быть удалён из папки."
                );
            }

            $newAvatar = FileModel::where('fileable_type', Listing::class)
                ->where('fileable_id', $listing->id)
                ->where('description', 'avatar')
                ->first();

            $this->assertNotNull($newAvatar);
            $this->assertNotEquals($oldAvatar->id, $newAvatar->id);
            $this->assertSame('cropped_second', $newAvatar->original_name);
        });
    }
}
