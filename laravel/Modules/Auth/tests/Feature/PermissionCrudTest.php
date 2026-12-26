<?php

namespace Modules\Auth\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Modules\Auth\Model\Permission\Model as Permission;
use Modules\Auth\Model\Role\Model as Role;
use Modules\Auth\Model\Users\Model as User;
use Modules\Chat\Tests\Support\ChatTestSnapshot;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PermissionCrudTest extends TestCase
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
        $maxPermissionIdBefore = (int) DB::table('permissions')->max('id');

        try {
            $callback($this->getAdminUser());
        } finally {
            $createdIds = DB::table('permissions')
                ->where('id', '>', $maxPermissionIdBefore)
                ->pluck('id')
                ->all();

            if (! empty($createdIds)) {
                DB::table('role_has_permissions')->whereIn('permission_id', $createdIds)->delete();
                DB::table('model_has_permissions')->whereIn('permission_id', $createdIds)->delete();
                DB::table('permissions')->whereIn('id', $createdIds)->delete();
            }

            DB::statement('ALTER TABLE permissions AUTO_INCREMENT = ' . ($maxPermissionIdBefore + 1));
            app(PermissionRegistrar::class)->forgetCachedPermissions();
            ChatTestSnapshot::restore($snapshot, 'permission_test:snapshot', 'permission-test-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    #[Test]
    public function permission_create_form_renders_all_required_fields(): void
    {
        $this->withDatabaseRollback(function (User $admin): void {
            $response = $this->actingAs($admin)->get(route('permission.create'));

            $response->assertOk();
            $response->assertSee(route('permission.store'), false);
            $response->assertSee('name="roles[]"', false);
            $response->assertSee('name="name"', false);
            $response->assertSee('name="slug"', false);
        });
    }

    #[Test]
    public function permission_crud_create_update_roles_sync_and_delete(): void
    {
        $this->withDatabaseRollback(function (User $admin): void {
            $roles = Role::orderBy('id')->get();
            $this->assertGreaterThanOrEqual(2, $roles->count(), 'Для теста нужно минимум 2 роли');

            $firstRole = $roles[0];
            $secondRole = $roles[1];

            $fakeName = 'create_fake_' . uniqid();
            $fakeSlug = 'Фейковое право ' . uniqid();

            // 1. Создание права с привязкой первой роли
            $storeResponse = $this->actingAs($admin)->post(route('permission.store'), [
                'name' => $fakeName,
                'slug' => $fakeSlug,
                'roles' => [$firstRole->id],
            ]);

            $storeResponse->assertRedirect(route('permission.index'));
            $storeResponse->assertSessionHasNoErrors();

            $created = Permission::where('name', $fakeName)->first();
            $this->assertNotNull($created, 'Право должно сохраниться в таблице permissions');
            $this->assertSame($fakeSlug, $created->slug);
            $this->assertEquals(
                [$firstRole->id],
                $created->roles()->pluck('id')->all(),
                'При создании к праву должна привязаться выбранная роль'
            );

            // 2. Открытие формы редактирования (/permission/{id}/edit)
            $editResponse = $this->actingAs($admin)->get(route('permission.edit', $created));
            $editResponse->assertOk();
            $editResponse->assertSee(route('permission.update', $created), false);
            $editResponse->assertSee($fakeName);
            $editResponse->assertSee($fakeSlug);

            // 3. Обновление права и смена привязанной роли на вторую
            $updatedName = $fakeName . '_updated';
            $updatedSlug = $fakeSlug . ' обновлённое';

            $updateResponse = $this->actingAs($admin)->put(route('permission.update', $created), [
                'name' => $updatedName,
                'slug' => $updatedSlug,
                'roles' => [$secondRole->id],
            ]);

            $updateResponse->assertRedirect();
            $updateResponse->assertSessionHasNoErrors();

            $created->refresh();
            $this->assertSame($updatedName, $created->name);
            $this->assertSame($updatedSlug, $created->slug);
            $this->assertEquals(
                [$secondRole->id],
                $created->roles()->pluck('id')->all(),
                'При обновлении привязанные роли должны обновиться'
            );

            // 4. Удаление права
            $deleteResponse = $this->actingAs($admin)->delete(route('permission.destroy', $created));
            $deleteResponse->assertRedirect(route('permission.index'));

            $this->assertNull(Permission::find($created->id), 'Право должно быть удалено из таблицы permissions');
            $this->assertSame(
                0,
                DB::table('role_has_permissions')->where('permission_id', $created->id)->count(),
                'Связи в role_has_permissions должны быть удалены'
            );
        });
    }

    #[Test]
    public function permission_validation_rejects_invalid_prefix_and_cyrillic_names(): void
    {
        $this->withDatabaseRollback(function (User $admin): void {
            $invalidNames = ['ddd_baran', 'create_баран', 'create_', 'create baran', 'Create_baran'];

            foreach ($invalidNames as $invalidName) {
                $response = $this->actingAs($admin)->post(route('permission.store'), [
                    'name' => $invalidName,
                    'slug' => 'Тест',
                ]);

                $response->assertSessionHasErrors('name');
                $this->assertNull(Permission::where('name', $invalidName)->first());
            }

            $validName = 'create_baran_' . uniqid();
            $this->actingAs($admin)->post(route('permission.store'), [
                'name' => $validName,
                'slug' => 'Тест',
            ])->assertSessionHasNoErrors();

            $created = Permission::where('name', $validName)->firstOrFail();

            foreach (['ddd_baran', 'update_баран'] as $invalidName) {
                $updateResponse = $this->actingAs($admin)->put(route('permission.update', $created), [
                    'name' => $invalidName,
                    'slug' => 'Тест',
                ]);

                $updateResponse->assertSessionHasErrors('name');
                $created->refresh();
                $this->assertSame($validName, $created->name);
            }
        });
    }
}
