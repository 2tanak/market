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

class DeleteAdvertsAvatarTest extends TestCase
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

    private function makeCroppedImage(string $filename = 'cropped_for_delete.jpg'): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'delete_avatar_') . '.jpg';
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
            'name' => 'Тест категория delete_avatar ' . uniqid(),
            'slug' => 'test-delete-avatar-cat-' . uniqid(),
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

            ChatTestSnapshot::restore($snapshot, 'adverts_delete_avatar:snapshot', 'adverts-delete-avatar-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    /**
     * 1. При удалении всего объявления картинка удаляется из базы и из папки.
     */
    #[Test]
    #[Group('check_avatar')]
    #[Group('delete_adverts_avatar')]
    public function deleting_listing_removes_avatar_from_database_and_folder(): void
    {
        $this->withDatabaseAndFilesRollback(function (User $user): void {
            $category = $this->createTestCategory();
            $uniqueTitle = 'Объявление для удаления с аватаром ' . uniqid();

            $this->resetAvatarService();
            $this->actingAs($user)->post(route('adverts.store'), [
                'title' => $uniqueTitle,
                'ads_category_id' => $category->id,
                'price' => 55000,
                'status' => 'active',
                'description' => 'Создано для проверки удаления',
                'image' => $this->makeCroppedImage('cropped_for_delete.jpg'),
            ])->assertSessionHasNoErrors()
                ->assertRedirect(route('adverts.index'));

            $listing = Listing::where('title', $uniqueTitle)->firstOrFail();

            $avatar = FileModel::where('fileable_type', Listing::class)
                ->where('fileable_id', $listing->id)
                ->where('description', 'avatar')
                ->first();

            $this->assertNotNull($avatar);
            $disk = Storage::disk($avatar->disk);
            $this->assertTrue($disk->exists($avatar->original_path));

            $this->resetAvatarService();
            $this->actingAs($user)
                ->delete(route('adverts.destroy', $listing))
                ->assertRedirect(route('adverts.index'));

            $this->assertDatabaseMissing('listings', ['id' => $listing->id]);
            $this->assertDatabaseMissing('files', ['id' => $avatar->id]);

            foreach (['original_path', 'large_path', 'medium_path', 'small_path'] as $versionField) {
                $this->assertFalse(
                    $disk->exists($avatar->{$versionField}),
                    "После удаления объявления файл {$versionField} ({$avatar->{$versionField}}) должен быть удалён из папки."
                );
            }
        });
    }
}
