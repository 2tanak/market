<?php

namespace Modules\Auth\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Modules\Auth\Model\Role\Model as Role;
use Modules\Auth\Model\Users\Model as User;
use Modules\Chat\Tests\Support\ChatTestSnapshot;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class RoleCrudTest extends TestCase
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
        $maxRoleIdBefore = (int) DB::table('roles')->max('id');

        try {
            $callback($this->getAdminUser());
        } finally {
            $createdIds = DB::table('roles')
                ->where('id', '>', $maxRoleIdBefore)
                ->pluck('id')
                ->all();

            if (! empty($createdIds)) {
                DB::table('role_has_permissions')->whereIn('role_id', $createdIds)->delete();
                DB::table('model_has_roles')->whereIn('role_id', $createdIds)->delete();
                DB::table('roles')->whereIn('id', $createdIds)->delete();
            }

            DB::statement('ALTER TABLE roles AUTO_INCREMENT = ' . ($maxRoleIdBefore + 1));
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            ChatTestSnapshot::restore($snapshot, 'role_test:snapshot', 'role-test-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    #[Test]
    public function role_create_form_renders_all_form_fields(): void
    {
        $this->withDatabaseRollback(function (User $admin): void {
            $response = $this->actingAs($admin)->get(route('role.create'));

            $response->assertOk();
            $response->assertSee(route('role.store'), false);
            $response->assertSee('name="name"', false);
            $response->assertSee('name="slug"', false);
        });
    }

    #[Test]
    public function role_crud_create_update_and_delete_with_form_fields(): void
    {
        $this->withDatabaseRollback(function (User $admin): void {
            $suffix = uniqid();
            $fakeName = 'fake_role_' . $suffix;
            $fakeSlug = 'Фейковая роль ' . $suffix;

            // 1. Создание роли со всеми полями из role/__form.blade.php
            $storeResponse = $this->actingAs($admin)->post(route('role.store'), [
                'name' => $fakeName,
                'slug' => $fakeSlug,
            ]);

            $storeResponse->assertRedirect(route('role.index'));
            $storeResponse->assertSessionHasNoErrors();

            $created = Role::where('name', $fakeName)->first();
            $this->assertNotNull($created, 'Роль должна сохраниться в таблице roles');
            $this->assertSame($fakeSlug, $created->slug);

            // 2. Открытие формы редактирования (/role/{id}/edit)
            $editResponse = $this->actingAs($admin)->get(route('role.edit', $created));
            $editResponse->assertOk();
            $editResponse->assertSee(route('role.update', $created), false);
            $editResponse->assertSee($fakeName);
            $editResponse->assertSee($fakeSlug);

            // 3. Обновление роли
            $updatedName = $fakeName . '_updated';
            $updatedSlug = $fakeSlug . ' обновлённая';

            $updateResponse = $this->actingAs($admin)->put(route('role.update', $created), [
                'name' => $updatedName,
                'slug' => $updatedSlug,
            ]);

            $updateResponse->assertRedirect();
            $updateResponse->assertSessionHasNoErrors();

            $created->refresh();
            $this->assertSame($updatedName, $created->name);
            $this->assertSame($updatedSlug, $created->slug);

            // 4. Удаление роли
            $deleteResponse = $this->actingAs($admin)->delete(route('role.destroy', $created));
            $deleteResponse->assertRedirect(route('role.index'));

            $this->assertNull(Role::find($created->id), 'Роль должна быть удалена из таблицы roles');
        });
    }
}
