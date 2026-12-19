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

#[Group('check_advert_avatar')]
class AdvertAvatarCrudTest extends TestCase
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

    private function makeCroppedImage(string $filename = 'advert_avatar.jpg'): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'advert_avatar_') . '.jpg';
        $img = imagecreatetruecolor(1200, 675);

        for ($i = 0; $i < 60; $i++) {
            $color = imagecolorallocate($img, ($i * 41) % 255, ($i * 71) % 255, ($i * 109) % 255);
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
            'slug' => 'test-advert-avatar-cat-' . uniqid(),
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

            ChatTestSnapshot::restore($snapshot, 'advert_avatar_crud:snapshot', 'advert-avatar-crud-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    #[Test]
    public function advert_form_renders_avatar_input_and_cropper_assets(): void
    {
        $this->withDatabaseAndFilesRollback(function (User $admin): void {
            $response = $this->actingAs($admin)->get(route('adverts.create'));

            $response->assertOk();
            $response->assertSee('id="image-input"', false);
            $response->assertSee('name="image"', false);
            $response->assertSee('/lib/scropper/scropper.css', false);
            $response->assertSee('/lib/scropper/scropper.js', false);
        });
    }

    #[Test]
    public function crud_parent_advert_with_avatar_creates_updates_and_deletes_files_in_db_and_disk(): void
    {
        $this->withDatabaseAndFilesRollback(function (User $admin): void {
            $category = $this->createTestCategory();
            $title = 'Объявление с главной картинкой ' . uniqid();

            // 1. CREATE: создаём родительское объявление с инпутом image (avatar)
            $this->resetAvatarService();
            $this->actingAs($admin)
                ->post(route('adverts.store'), [
                    'title' => $title,
                    'ads_category_id' => $category->id,
                    'price' => 50000,
                    'status' => 'active',
                    'description' => 'Описание тестового объявления с аватаром',
                    'image' => $this->makeCroppedImage('parent_main_first.jpg'),
                ])
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('adverts.index'));

            $listing = Listing::where('title', $title)->first();
            $this->assertNotNull($listing, 'Родительское объявление должно сохраниться в listings.');
            $this->assertNull($listing->parent_id);

            $firstAvatar = FileModel::where('fileable_type', Listing::class)
                ->where('fileable_id', $listing->id)
                ->where('description', 'avatar')
                ->first();

            $this->assertNotNull($firstAvatar, 'Запись главной картинки должна создаться в таблице files.');
            $this->assertSame('parent_main_first', $firstAvatar->original_name);
            $this->assertSame('public', $firstAvatar->disk);

            $disk = Storage::disk($firstAvatar->disk);
            foreach (['original_path', 'large_path', 'medium_path', 'small_path'] as $field) {
                $path = $firstAvatar->{$field};
                $this->assertNotEmpty($path, "Поле {$field} не должно быть пустым.");
                $this->assertTrue($disk->exists($path), "Файл {$field} ({$path}) должен существовать на диске.");
                $this->assertGreaterThan(0, $disk->size($path));
            }

            // 2. READ: на странице редактирования отображается превью текущей главной картинки
            $editResponse = $this->actingAs($admin)->get(route('adverts.edit', $listing));
            $editResponse->assertOk();
            $editResponse->assertSee('id="image-input"', false);
            $editResponse->assertSee($disk->url($firstAvatar->large_path), false);

            // 3. UPDATE (с заменой картинки): старая запись и файл удаляются, новая создаётся
            $updatedTitle = $title . ' (обновлён)';
            $this->resetAvatarService();
            $this->actingAs($admin)
                ->put(route('adverts.update', $listing), [
                    'title' => $updatedTitle,
                    'ads_category_id' => $category->id,
                    'price' => 55000,
                    'status' => 'active',
                    'description' => 'Обновлённое описание',
                    'lang' => app()->getLocale(),
                    'image' => $this->makeCroppedImage('parent_main_second.jpg'),
                ])
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('adverts.edit', ['advert' => $listing->id, 'lang' => app()->getLocale()]));

            $this->assertDatabaseMissing('files', ['id' => $firstAvatar->id]);
            foreach (['original_path', 'large_path', 'medium_path', 'small_path'] as $field) {
                $this->assertFalse(
                    $disk->exists($firstAvatar->{$field}),
                    "Старый файл {$field} ({$firstAvatar->{$field}}) должен быть удалён с диска."
                );
            }

            $secondAvatar = FileModel::where('fileable_type', Listing::class)
                ->where('fileable_id', $listing->id)
                ->where('description', 'avatar')
                ->first();

            $this->assertNotNull($secondAvatar, 'Новая запись главной картинки должна появиться в files.');
            $this->assertNotEquals($firstAvatar->id, $secondAvatar->id);
            $this->assertSame('parent_main_second', $secondAvatar->original_name);
            $this->assertTrue($disk->exists($secondAvatar->original_path));

            // 4. UPDATE (без новой картинки): текущий аватар остаётся нетронутым
            $this->resetAvatarService();
            $this->actingAs($admin)
                ->put(route('adverts.update', $listing), [
                    'title' => $updatedTitle,
                    'ads_category_id' => $category->id,
                    'price' => 60000,
                    'status' => 'active',
                    'description' => 'Обновление цены без смены картинки',
                    'lang' => app()->getLocale(),
                ])
                ->assertSessionHasNoErrors()
                ->assertRedirect(route('adverts.edit', ['advert' => $listing->id, 'lang' => app()->getLocale()]));

            $this->assertDatabaseHas('files', ['id' => $secondAvatar->id]);
            $this->assertTrue($disk->exists($secondAvatar->original_path));

            // 5. DELETE: при удалении объявления удаляются запись из files и файлы на диске
            $this->resetAvatarService();
            $this->actingAs($admin)
                ->delete(route('adverts.destroy', $listing))
                ->assertRedirect(route('adverts.index'));

            $this->assertDatabaseMissing('listings', ['id' => $listing->id]);
            $this->assertDatabaseMissing('files', ['id' => $secondAvatar->id]);

            foreach (['original_path', 'large_path', 'medium_path', 'small_path'] as $field) {
                $this->assertFalse(
                    $disk->exists($secondAvatar->{$field}),
                    "После удаления объявления файл {$field} ({$secondAvatar->{$field}}) должен быть удалён с диска."
                );
            }
        });
    }
}
