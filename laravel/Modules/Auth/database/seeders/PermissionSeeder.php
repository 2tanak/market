<?php

namespace Modules\Auth\database\seeders;

use Illuminate\Database\Seeder;
use Modules\Auth\Model\Permission\Model as Permission;
use Modules\Auth\Model\Role\Model as Role;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        // Сбрасываем кэш разрешений Spatie (обязательно для сидеров)
        app()[\Spatie\Permission\PermissionRegistrar::class]->forgetCachedPermissions();

        $permissions = [
            // Дизайн / Статьи
            ['name' => 'view_design', 'slug' => 'Чтение статьи'],
            ['name' => 'create_design', 'slug' => 'Добавить статью'],
            ['name' => 'update_design', 'slug' => 'Обновить статью'],
            ['name' => 'delete_design', 'slug' => 'Удалить статью'],

            // Права ролей
            ['name' => 'create_permission_role', 'slug' => 'Добавить права роли'],
            ['name' => 'delete_permission_role', 'slug' => 'Удалить права роли'],

            // Объявления
            ['name' => 'view_advert', 'slug' => 'Просмотр объявлений'],
            ['name' => 'create_advert', 'slug' => 'Создание объявлений'],
            ['name' => 'update_advert', 'slug' => 'Редактирование объявлений'],
            ['name' => 'delete_advert', 'slug' => 'Удаление объявлений'],

            // Категории объявлений
            ['name' => 'view_category', 'slug' => 'Просмотр категорий'],
            ['name' => 'create_category', 'slug' => 'Создание категорий'],
            ['name' => 'update_category', 'slug' => 'Редактирование категорий'],
            ['name' => 'delete_category', 'slug' => 'Удаление категорий'],

            // Атрибуты объявлений
            ['name' => 'view_attribute', 'slug' => 'Просмотр атрибутов'],
            ['name' => 'create_attribute', 'slug' => 'Создание атрибутов'],
            ['name' => 'update_attribute', 'slug' => 'Редактирование атрибутов'],
            ['name' => 'delete_attribute', 'slug' => 'Удаление атрибутов'],

            // Пользователи
            ['name' => 'view_user', 'slug' => 'Просмотр пользователей'],
            ['name' => 'create_user', 'slug' => 'Создание пользователей'],
            ['name' => 'update_user', 'slug' => 'Редактирование пользователей'],
            ['name' => 'delete_user', 'slug' => 'Удаление пользователей'],

            // Роли
            ['name' => 'view_role', 'slug' => 'Просмотр ролей'],
            ['name' => 'create_role', 'slug' => 'Создание ролей'],
            ['name' => 'update_role', 'slug' => 'Редактирование ролей'],
            ['name' => 'delete_role', 'slug' => 'Удаление ролей'],

            // Права
            ['name' => 'view_permission', 'slug' => 'Просмотр прав'],
            ['name' => 'create_permission', 'slug' => 'Создание прав'],
            ['name' => 'update_permission', 'slug' => 'Редактирование прав'],
            ['name' => 'delete_permission', 'slug' => 'Удаление прав'],

            // Чаты
            ['name' => 'view_chat', 'slug' => 'Просмотр чатов'],

            // Блог
            ['name' => 'view_blog', 'slug' => 'Просмотр блога'],
            ['name' => 'create_blog', 'slug' => 'Создание статей блога'],
            ['name' => 'update_blog', 'slug' => 'Редактирование статей блога'],
            ['name' => 'delete_blog', 'slug' => 'Удаление статей блога'],

            // Профиль
            ['name' => 'view_profile', 'slug' => 'Просмотр профиля'],
            ['name' => 'update_profile', 'slug' => 'Редактирование профиля'],
        ];

        foreach ($permissions as $permission) {
            Permission::updateOrCreate(
                ['name' => $permission['name']],
                ['slug' => $permission['slug']]
            );
        }

        // Роли user выдаём только права на объявления, чат и профиль
        $userRole = Role::where('name', 'user')->first();
        if ($userRole) {
            $userRole->syncPermissions([
                'view_advert',
                'create_advert',
                'update_advert',
                'delete_advert',
                'view_chat',
                'view_profile',
                'update_profile',
            ]);
        }
    }
}
