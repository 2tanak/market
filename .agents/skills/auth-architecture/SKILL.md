---
name: auth-architecture
description: Карта файлов, ролей, прав Spatie, политик (UserPolicy, RolePolicy, PermissionPolicy), маршрутов и сквозных цепочек модуля Auth (авторизация, пользователи, роли, права, профиль и аватар) проекта market. Используй при любых задачах по Auth, правам, политикам и профилю.
---

# Архитектура модуля `Auth`

## Карта файлов

| Компонент | Путь от корня (`market/`) | Назначение |
| :--- | :--- | :--- |
| `User Model` | `laravel/Modules/Auth/app/Model/Users/Model.php` | Основная модель `users` (`config/auth.php`), `HasRoles`, `HasApiTokens`, `files()` (`morphMany`), `$dispatchesEvents['saved'] => UserSaving::class` |
| `UserSaving` | `laravel/Modules/Auth/app/Events/UserSaving.php` | Событие сохранения пользователя → `AvatarImageListener` (`AvatarServiceProvider`) |
| `ProfileController` | `laravel/Modules/Auth/app/Http/Controllers/ProfileController.php` | Профиль пользователя: `avatar()`, `updateAvatar()`, `edit()`, `update()` с `Gate::authorize('viewProfile'|'updateProfile', $user)` |
| `ProfileValidation` | `laravel/Modules/Auth/app/Validations/ProfileValidation.php` | Валидация редактирования профиля (`email`, `first_name`, `last_name`, `phone`, опционально `password` + `confirmed`) |
| `UserController` | `laravel/Modules/Auth/app/Http/Controllers/UserController.php` | Админский CRUD пользователей (`MainCrudMethod`, `UserUpdateAction`, `DeleteAction`) |
| `RolesController` | `laravel/Modules/Auth/app/Http/Controllers/RolesController.php` | Админский CRUD ролей |
| `PermissionsController` | `laravel/Modules/Auth/app/Http/Controllers/PermissionsController.php` | Админский CRUD прав |
| `AuthController` | `laravel/Modules/Auth/app/Http/Controllers/AuthController.php` | Вход, регистрация, выход (web) |
| `Api\AuthController` | `laravel/Modules/Auth/app/Http/Controllers/Api/AuthController.php` | API-вход (`login` → JSON `{ user: UserResource, token }` / `401` / `422`), `logout`, `register` |
| `UserResource` | `laravel/Modules/Auth/app/Http/Resources/UserResource.php` | API-ресурс пользователя (`$wrap = null`): поля `users` + `roles` и сгруппированные по сущности `permissions` (`advert`, `profile`, ..., отсортированные в порядке `view`/`create`/`update`/`delete`; для `admin` — все права) |
| `AuthRequest` | `laravel/Modules/Auth/app/Http/Requests/AuthRequest.php` | Валидация входа (`email`, `password` min:8, сообщения на русском; при `api/*` отдаёт JSON 422 `{ message, errors }`) |
| `Auth api routes` | `laravel/Modules/Auth/routes/api.php` | `POST /api/login` (`api.login`), `GET /api/user`, `POST /api/verify-token` (`auth:sanctum`) |
| `UserPolicy` | `laravel/Modules/Auth/app/Policies/UserPolicy.php` | Политика пользователей и профиля (`list`, `view`, `create`, `update`, `delete`, `viewProfile`, `updateProfile`) |
| `RolePolicy` | `laravel/Modules/Auth/app/Policies/RolePolicy.php` | Политика ролей |
| `PermissionPolicy` | `laravel/Modules/Auth/app/Policies/PermissionPolicy.php` | Политика прав |
| `AuthServiceProvider` | `laravel/Modules/Auth/app/Providers/AuthServiceProvider.php` | Регистрация `Gate::policy(User|Role|Permission, ...)` |
| `PermissionSeeder` | `laravel/Modules/Auth/database/seeders/PermissionSeeder.php` | Сидер всех прав Spatie и выдача прав роли `user` |
| `Auth routes` | `laravel/Modules/Auth/routes/web.php` | `login`, `registration`, `logout`, `user`, `role`, `permission`, `admin/profile/avatar`, `admin/profile/edit` |
| `Profile views` | `laravel/Modules/Auth/resources/views/profile/` | `avatar.blade.php` (`admin::components.image` + `scropper`), `edit.blade.php` |

## Алгоритм работы политик и прав (Spatie + Gate)

1. В `AppServiceProvider::boot()` действует `Gate::before`: роль `admin` автоматически проходит любые проверки.
2. Все права объявляются в `PermissionSeeder` (`Permission::updateOrCreate(['name' => ..., 'slug' => ...])`) и раздаются роли `user` через `$userRole->syncPermissions([...])`.
3. Политики в `Modules/<Модуль>/app/Policies/` проверяют строго права (`$user->can('<permission>')`) и при необходимости владение сущностью (`(int) $user->id === (int) $target->id`).
4. Политики регистрируются в `boot()` сервис-провайдера модуля через `Gate::policy(...)`.
5. В сайдбаре `Modules/Admin/resources/views/__block/sidebar.blade.php` пункты меню скрываются через `@can(...)` / `@canany([...])`.

## Сквозные цепочки (End-to-End Flows)

### 1. Редактирование данных профиля (`check_profile`)
- `Шаблон (sidebar.blade.php → auth::profile.edit):` пункт «Профиль → Данные профиля» (`@can('view_profile')`) → `GET /admin/profile/edit` → форма `PUT /admin/profile/edit` (`email`, `first_name`, `last_name`, `phone`, `password`, `password_confirmation`)
- `Route (Modules/Auth/routes/web.php):` `GET/PUT /admin/profile/edit` (`auth.admin`, `admin.profile.edit`, `admin.profile.update`) → `ProfileController@edit` / `ProfileController@update`
- `Backend (ProfileController / UserPolicy / ProfileValidation):` `Gate::authorize('viewProfile'|'updateProfile', auth()->user())` (`view_profile` / `update_profile`) → `ProfileValidation` → `$user->fill($validated); $user->save()`
- `Отклик / UI:` редирект на `route('admin.profile.edit')` с `session('success')`
- `Тесты:` `make check_profile` → `Modules/Auth/tests/Feature/ProfileEditTest.php` + `make check_avatar`

### 2. Загрузка и замена аватара профиля (`check_avatar`)
- `Шаблон (sidebar.blade.php → auth::profile.avatar):` пункт «Профиль → Аватар» (`@can('view_profile')`) → `GET /admin/profile/avatar` → `@include('admin::components.image', ['model' => $user])` + `scropper.js` + `avatar_scopper.js` → `PUT /admin/profile/avatar`
- `Route (Modules/Auth/routes/web.php):` `GET/PUT /admin/profile/avatar` (`auth.admin`, `admin.profile.avatar`, `admin.profile.avatar.update`) → `ProfileController@avatar` / `ProfileController@updateAvatar`
- `Backend (ProfileController → UserSaving → AvatarImageListener → AvatarService):` `Gate::authorize('updateProfile', $user)` → валидация `image` (`required|image|mimes:jpeg,png,jpg,webp|min:5|max:5120`) → `$user->save()` → событие `saved` (`UserSaving`) → `AvatarService::save($user)` удаляет старый файл с `description = 'avatar'` и сохраняет новый в `storage/app/public/uploads/YYYY/MM/avatar` + запись в `files` (`fileable_type = User::class`, `description = 'avatar'`)
- `Удаление при удалении юзера:` `DELETE /user/{user}` → `Modules\Entity\Actions\Base\DeleteAction` → `$model->files()->delete()` + `DeleteFilesJob::dispatch($filesByDisk)` (воркер `laravel-worker`)
- `Тесты:` `make check_avatar` → `Modules/Auth/tests/Feature/ProfileAvatarTest.php`

### 3. API-вход для мобильного клиента / React Native (`check_api_auth` / `check_api_login`)
- `Route (Modules/Auth/routes/api.php):` `POST /api/login` (`api.login`, публичный, без `auth:sanctum`) → `Modules\Auth\Http\Controllers\Api\AuthController@login`
- `Валидация (AuthRequest):` `email` (`required|email`) и `password` (`required|string|min:8`), без `device_name`. При ошибке валидации `bootstrap/app.php` (`shouldRenderJsonWhen api/*`) отдаёт `422` JSON `{ message, errors: { email: [...], password: [...] } }`
- `Backend (Api\AuthController@login → TokenService → UserResource):` проверяет `User::where('email', ...)` + `Hash::check`; при ошибке — `401` `{ message: 'Unauthorized' }`; при успехе — `TokenService::verify_token($user)` (если `$request->hasSession()` — также `Auth::login`, `session()->regenerate()` и `session(['api_token' => $token])`), возвращает `200` `{ user: UserResource, token }` (с `roles` и сгруппированными по сущности `permissions`; такой же `UserResource` возвращает `GET /api/user`)
- `Тесты:` `make check_api_auth` → `make check_api_login` → `Modules/Auth/tests/Feature/ApiLoginTest.php`
