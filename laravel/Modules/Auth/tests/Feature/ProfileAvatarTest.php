<?php

namespace Modules\Auth\Tests\Feature;

use App\Services\Avatar\Avatar;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Auth\Model\Users\Model as User;
use Modules\Chat\Tests\Support\ChatTestSnapshot;
use Modules\Entity\Model\File\Model as FileModel;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('check_avatar')]
class ProfileAvatarTest extends TestCase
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

    private function makeCroppedImage(string $filename = 'cropped_avatar.jpg'): UploadedFile
    {
        $tmpPath = tempnam(sys_get_temp_dir(), 'profile_avatar_') . '.jpg';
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

    private function createTestUser(): User
    {
        $user = User::create([
            'name' => 'Avatar Test User ' . uniqid(),
            'email' => 'avatar_test_' . uniqid() . '@mail.ru',
            'password' => '12345678',
            'blocked' => 0,
        ]);

        $user->assignRole('user');

        return $user;
    }

    private function withDatabaseAndFilesRollback(callable $callback): void
    {
        $snapshot = ChatTestSnapshot::capture();
        $maxFileIdBefore = (int) DB::table('files')->max('id');
        $maxUserIdBefore = (int) DB::table('users')->max('id');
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

            DB::table('model_has_roles')->where('model_id', '>', $maxUserIdBefore)->delete();
            DB::table('files')->where('id', '>', $maxFileIdBefore)->delete();
            DB::table('users')->where('id', '>', $maxUserIdBefore)->delete();

            DB::statement('ALTER TABLE files AUTO_INCREMENT = ' . ($maxFileIdBefore + 1));
            DB::statement('ALTER TABLE users AUTO_INCREMENT = ' . ($maxUserIdBefore + 1));

            foreach ($this->tempFiles as $tmpPath) {
                if (is_file($tmpPath)) {
                    @unlink($tmpPath);
                }
            }
            $this->tempFiles = [];

            ChatTestSnapshot::restore($snapshot, 'profile_avatar_test:snapshot', 'profile-avatar-test-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    #[Test]
    public function profile_avatar_page_renders_image_input_and_cropper_assets(): void
    {
        $this->withDatabaseAndFilesRollback(function (User $admin): void {
            $response = $this->actingAs($admin)->get(route('admin.profile.avatar'));

            $response->assertOk();
            $response->assertViewIs('auth::profile.avatar');
            $response->assertSee(route('admin.profile.avatar.update'), false);
            $response->assertSee('id="image-input"', false);
            $response->assertSee('/lib/scropper/scropper.css', false);
            $response->assertSee('/lib/scropper/scropper.js', false);
        });
    }

    #[Test]
    public function uploading_cropped_avatar_saves_file_linked_to_user_and_creates_all_versions_in_folder(): void
    {
        $this->withDatabaseAndFilesRollback(function (): void {
            $user = $this->createTestUser();

            $this->resetAvatarService();

            $response = $this->actingAs($user)->put(route('admin.profile.avatar.update'), [
                'image' => $this->makeCroppedImage('cropped_profile.jpg'),
            ]);

            $response->assertSessionHasNoErrors();
            $response->assertRedirect(route('admin.profile.avatar'));

            $avatar = FileModel::where('fileable_type', User::class)
                ->where('fileable_id', $user->id)
                ->where('description', 'avatar')
                ->first();

            $this->assertNotNull($avatar, 'Запись аватара должна сохраниться в files с привязкой к пользователю.');
            $this->assertSame('cropped_profile', $avatar->original_name);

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

    #[Test]
    public function replacing_user_avatar_deletes_old_image_from_database_and_folder(): void
    {
        $this->withDatabaseAndFilesRollback(function (): void {
            $user = $this->createTestUser();

            $this->resetAvatarService();
            $this->actingAs($user)->put(route('admin.profile.avatar.update'), [
                'image' => $this->makeCroppedImage('cropped_first.jpg'),
            ])->assertSessionHasNoErrors()
                ->assertRedirect(route('admin.profile.avatar'));

            $oldAvatar = FileModel::where('fileable_type', User::class)
                ->where('fileable_id', $user->id)
                ->where('description', 'avatar')
                ->first();

            $this->assertNotNull($oldAvatar);
            $oldDisk = Storage::disk($oldAvatar->disk);
            $this->assertTrue($oldDisk->exists($oldAvatar->original_path));

            $this->resetAvatarService();
            $this->actingAs($user)->put(route('admin.profile.avatar.update'), [
                'image' => $this->makeCroppedImage('cropped_second.jpg'),
            ])->assertSessionHasNoErrors()
                ->assertRedirect(route('admin.profile.avatar'));

            $this->assertDatabaseMissing('files', ['id' => $oldAvatar->id]);

            foreach (['original_path', 'large_path', 'medium_path', 'small_path'] as $versionField) {
                $this->assertFalse(
                    $oldDisk->exists($oldAvatar->{$versionField}),
                    "Старый файл {$versionField} ({$oldAvatar->{$versionField}}) должен быть удалён из папки."
                );
            }

            $newAvatar = FileModel::where('fileable_type', User::class)
                ->where('fileable_id', $user->id)
                ->where('description', 'avatar')
                ->first();

            $this->assertNotNull($newAvatar);
            $this->assertNotEquals($oldAvatar->id, $newAvatar->id);
            $this->assertSame('cropped_second', $newAvatar->original_name);
        });
    }

    #[Test]
    public function deleting_user_removes_avatar_from_database_and_folder(): void
    {
        $this->withDatabaseAndFilesRollback(function (User $admin): void {
            $user = $this->createTestUser();

            $this->resetAvatarService();
            $this->actingAs($user)->put(route('admin.profile.avatar.update'), [
                'image' => $this->makeCroppedImage('cropped_for_delete.jpg'),
            ])->assertSessionHasNoErrors()
                ->assertRedirect(route('admin.profile.avatar'));

            $avatar = FileModel::where('fileable_type', User::class)
                ->where('fileable_id', $user->id)
                ->where('description', 'avatar')
                ->first();

            $this->assertNotNull($avatar);
            $disk = Storage::disk($avatar->disk);
            $this->assertTrue($disk->exists($avatar->original_path));

            $this->resetAvatarService();
            $this->actingAs($admin)
                ->delete(route('user.destroy', $user))
                ->assertRedirect(route('user.index'));

            $this->assertDatabaseMissing('users', ['id' => $user->id]);
            $this->assertDatabaseMissing('files', ['id' => $avatar->id]);

            foreach (['original_path', 'large_path', 'medium_path', 'small_path'] as $versionField) {
                $this->assertFalse(
                    $disk->exists($avatar->{$versionField}),
                    "После удаления пользователя файл {$versionField} ({$avatar->{$versionField}}) должен быть удалён из папки."
                );
            }
        });
    }
}
