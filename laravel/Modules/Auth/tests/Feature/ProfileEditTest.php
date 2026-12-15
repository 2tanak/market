<?php

namespace Modules\Auth\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Auth\Model\Users\Model as User;
use Modules\Chat\Tests\Support\ChatTestSnapshot;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('check_profile')]
class ProfileEditTest extends TestCase
{
    private function createTestUser(bool $withUserRole = true): User
    {
        $user = User::create([
            'name' => 'Profile Test ' . uniqid(),
            'first_name' => 'Иван',
            'last_name' => 'Иванов',
            'email' => 'profile_test_' . uniqid() . '@mail.ru',
            'phone' => '+7 (701) 111-22-33',
            'password' => '12345678',
            'blocked' => 0,
        ]);

        if ($withUserRole) {
            $user->assignRole('user');
        }

        return $user;
    }

    private function withDatabaseRollback(callable $callback): void
    {
        $snapshot = ChatTestSnapshot::capture();
        $maxUserIdBefore = (int) DB::table('users')->max('id');

        try {
            $callback();
        } finally {
            DB::table('model_has_roles')->where('model_id', '>', $maxUserIdBefore)->delete();
            DB::table('users')->where('id', '>', $maxUserIdBefore)->delete();
            DB::statement('ALTER TABLE users AUTO_INCREMENT = ' . ($maxUserIdBefore + 1));

            ChatTestSnapshot::restore($snapshot, 'profile_edit_test:snapshot', 'profile-edit-test-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    #[Test]
    public function profile_edit_form_updates_user_data_successfully(): void
    {
        $this->withDatabaseRollback(function (): void {
            $user = $this->createTestUser();

            // 1. Форма редактирования профиля открывается со всеми полями
            $pageResponse = $this->actingAs($user)->get(route('admin.profile.edit'));
            $pageResponse->assertOk();
            $pageResponse->assertViewIs('auth::profile.edit');
            $pageResponse->assertSee(route('admin.profile.update'), false);
            $pageResponse->assertSee('name="email"', false);
            $pageResponse->assertSee('name="first_name"', false);
            $pageResponse->assertSee('name="last_name"', false);
            $pageResponse->assertSee('name="phone"', false);
            $pageResponse->assertSee('name="password"', false);
            $pageResponse->assertSee('name="password_confirmation"', false);

            // 2. Обновляем данные профиля без смены пароля
            $newEmail = 'profile_updated_' . uniqid() . '@mail.ru';
            $updateResponse = $this->actingAs($user)->put(route('admin.profile.update'), [
                'email' => $newEmail,
                'first_name' => 'Алексей',
                'last_name' => 'Петров',
                'phone' => '+7 (777) 555-44-33',
                'password' => '',
                'password_confirmation' => '',
            ]);

            $updateResponse->assertSessionHasNoErrors();
            $updateResponse->assertRedirect(route('admin.profile.edit'));

            $user->refresh();
            $this->assertSame($newEmail, $user->email);
            $this->assertSame('Алексей', $user->first_name);
            $this->assertSame('Петров', $user->last_name);
            $this->assertSame('77775554433', $user->phone);
            $this->assertTrue(Hash::check('12345678', $user->password));

            // 3. Обновляем пароль через форму
            $passwordResponse = $this->actingAs($user)->put(route('admin.profile.update'), [
                'email' => $newEmail,
                'first_name' => 'Алексей',
                'last_name' => 'Петров',
                'phone' => '+7 (777) 555-44-33',
                'password' => 'newpass123',
                'password_confirmation' => 'newpass123',
            ]);

            $passwordResponse->assertSessionHasNoErrors();
            $passwordResponse->assertRedirect(route('admin.profile.edit'));

            $user->refresh();
            $this->assertTrue(Hash::check('newpass123', $user->password));
        });
    }

    #[Test]
    public function user_without_profile_permissions_gets_403(): void
    {
        $this->withDatabaseRollback(function (): void {
            $user = $this->createTestUser(false);

            $this->actingAs($user)->get(route('admin.profile.edit'))->assertForbidden();
            $this->actingAs($user)->put(route('admin.profile.update'), [
                'email' => $user->email,
                'first_name' => 'Тест',
            ])->assertForbidden();
            $this->actingAs($user)->get(route('admin.profile.avatar'))->assertForbidden();
            $this->actingAs($user)->put(route('admin.profile.avatar.update'), [])->assertForbidden();
        });
    }
}
