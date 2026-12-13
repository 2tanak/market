<?php

namespace Modules\Auth\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Modules\Auth\Model\Role\Model as Role;
use Modules\Auth\Model\Users\Model as User;
use Modules\Chat\Tests\Support\ChatTestSnapshot;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class UserCrudTest extends TestCase
{
    private function getAdminUser(): User
    {
        return User::where('email', 'admin@mail.ru')->first()
            ?? User::where('blocked', 0)->first()
            ?? User::firstOrFail();
    }

    private function withDatabaseRollback(callable $callback): void
    {
        $snapshot = ChatTestSnapshot::capture();
        $maxUserIdBefore = (int) DB::table('users')->max('id');

        try {
            $callback($this->getAdminUser());
        } finally {
            $createdIds = DB::table('users')
                ->where('id', '>', $maxUserIdBefore)
                ->pluck('id')
                ->all();

            if (! empty($createdIds)) {
                DB::table('model_has_roles')->whereIn('model_id', $createdIds)->delete();
                DB::table('model_has_permissions')->whereIn('model_id', $createdIds)->delete();
                DB::table('users')->whereIn('id', $createdIds)->delete();
            }

            DB::statement('ALTER TABLE users AUTO_INCREMENT = ' . ($maxUserIdBefore + 1));
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            ChatTestSnapshot::restore($snapshot, 'user_test:snapshot', 'user-test-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    #[Test]
    public function user_create_form_renders_all_form_fields(): void
    {
        $this->withDatabaseRollback(function (User $admin): void {
            $response = $this->actingAs($admin)->get(route('user.create'));

            $response->assertOk();
            $response->assertSee(route('user.store'), false);
            $response->assertSee('name="roles[]"', false);
            $response->assertSee('name="email"', false);
            $response->assertSee('name="first_name"', false);
            $response->assertSee('name="last_name"', false);
            $response->assertSee('name="phone"', false);
            $response->assertSee('name="blocked"', false);
            $response->assertSee('name="password"', false);
            $response->assertSee('name="password_confirmation"', false);
        });
    }

    #[Test]
    public function user_crud_create_update_and_delete_with_form_fields(): void
    {
        $this->withDatabaseRollback(function (User $admin): void {
            $roles = Role::orderBy('id')->get();
            $this->assertGreaterThanOrEqual(2, $roles->count(), 'Для теста нужно минимум 2 роли');

            $firstRole = $roles[0];
            $secondRole = $roles[1];

            $suffix = uniqid();
            $fakeEmail = "fake_user_{$suffix}@example.test";
            $fakePassword = 'SecretPassword123';

            // 1. Создание пользователя со всеми полями из user/__form.blade.php
            $storeResponse = $this->actingAs($admin)->post(route('user.store'), [
                'roles' => [$firstRole->id],
                'email' => $fakeEmail,
                'first_name' => 'Иван',
                'last_name' => 'Тестовый',
                'phone' => '+7 (999) 123-45-67',
                'blocked' => '1',
                'password' => $fakePassword,
                'password_confirmation' => $fakePassword,
            ]);

            $storeResponse->assertRedirect(route('user.index'));
            $storeResponse->assertSessionHasNoErrors();

            $created = User::where('email', $fakeEmail)->first();
            $this->assertNotNull($created, 'Пользователь должен сохраниться в таблице users');
            $this->assertSame('Иван', $created->first_name);
            $this->assertSame('Тестовый', $created->last_name);
            $this->assertSame('79991234567', (string) $created->phone);
            $this->assertSame(1, (int) $created->blocked);
            $this->assertTrue(Hash::check($fakePassword, $created->password));
            $this->assertEquals(
                [$firstRole->id],
                $created->roles()->pluck('id')->all(),
                'При создании пользователю должна привязаться выбранная роль'
            );

            // 2. Открытие формы редактирования (/user/{id}/edit)
            $editResponse = $this->actingAs($admin)->get(route('user.edit', $created));
            $editResponse->assertOk();
            $editResponse->assertSee(route('user.update', $created), false);
            $editResponse->assertSee($fakeEmail);
            $editResponse->assertSee('Иван');
            $editResponse->assertSee('Тестовый');

            // 3. Обновление пользователя (смена полей и роли, пароль оставляем пустым — старый должен сохраниться)
            $updatedEmail = "fake_user_updated_{$suffix}@example.test";

            $updateResponse = $this->actingAs($admin)->put(route('user.update', $created), [
                'roles' => [$secondRole->id],
                'email' => $updatedEmail,
                'first_name' => 'Пётр',
                'last_name' => 'Обновлённый',
                'phone' => '+7 (701) 555-66-77',
                'blocked' => '0',
                'password' => '',
                'password_confirmation' => '',
            ]);

            $updateResponse->assertRedirect();
            $updateResponse->assertSessionHasNoErrors();

            $created->refresh();
            $this->assertSame($updatedEmail, $created->email);
            $this->assertSame('Пётр', $created->first_name);
            $this->assertSame('Обновлённый', $created->last_name);
            $this->assertSame('77015556677', (string) $created->phone);
            $this->assertSame(0, (int) $created->blocked);
            $this->assertTrue(
                Hash::check($fakePassword, $created->password),
                'При пустом поле password при обновлении старый пароль должен сохраниться'
            );
            $this->assertEquals(
                [$secondRole->id],
                $created->roles()->pluck('id')->all(),
                'При обновлении роль пользователя должна обновиться'
            );

            // 4. Удаление пользователя
            $deleteResponse = $this->actingAs($admin)->delete(route('user.destroy', $created));
            $deleteResponse->assertRedirect(route('user.index'));

            $this->assertNull(User::find($created->id), 'Пользователь должен быть удалён из таблицы users');
            $this->assertSame(
                0,
                DB::table('model_has_roles')->where('model_id', $created->id)->count(),
                'Связи в model_has_roles должны быть удалены'
            );
        });
    }
}
