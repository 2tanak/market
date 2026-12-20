---
name: translations-architecture
description: Полная карта файлов, таблиц БД (translations, sys_lang), полиморфной связи relTrans(), сохранения переводов в UpdateAction и вывода переведённых полей через Presenter и UniversalLogic::getTransField() в проекте market. Используй при любых задачах, доработках и отладке мультиязычности.
---

# Архитектура механизма переводов (Translations)

## Карта файлов

| Компонент | Точный путь от корня проекта (`market/`) | Назначение |
| :--- | :--- | :--- |
| `SysLang` | `laravel/Modules/Entity/Model/SysLang/SysLang.php` | Справочник языков (`sys_lang`: `sys_key`, `name`; `getAr()` возвращает `['ru' => 'Русский', ...]`) |
| `Translation` | `laravel/Modules/Entity/Model/Translation/Model.php` | Полиморфная модель переводов (`table = 'translations'`, `$fillable = ['name', 'title', 'description', 'lang']`, `transable() -> morphTo()`) |
| Миграция `translations` | `laravel/Modules/Entity/database/migrations/2024_10_18_200518_create_translations_table.php` | Таблица `translations`: `id`, `name`, `lang`, `description`, `title`, `transable_id`, `transable_type`, timestamps |
| `ModelParent` | `laravel/Modules/Entity/ModelParent.php` | Базовый класс переводимых моделей — подключает трейт `UniversalLogic` |
| `UniversalLogic` | `laravel/Modules/Entity/Traits/UniversalLogic.php` | Связь `relTrans() -> morphMany(Translation::class, 'transable')`, `initializeUniversalLogic()` (`$this->lang = CurrentLang::url()`), чтение перевода `getTransField($field, $v)` |
| `CurrentLang` | `laravel/app/Helper/CurrentLang.php` | Хелпер определения текущей локали (`url()` возвращает `app()->getLocale()`, для `/administrator` берёт `?lang=`) |
| `SetLocale` | `laravel/Modules/Admin/app/Http/Middleware/SetLocale.php` | Middleware в группах `web` и `api` (`bootstrap/app.php`): определяет локаль из `?lang=`, заголовка `X-Locale` (проставляется в `axios` из `window.appLocale` в `head.blade.php` / `bootstrap.js`) или `session('locale')` (при `$request->hasSession()`), ставит `app()->setLocale(...)` и `View::share('lang', ...)` |
| `MainSystemMethods` | `laravel/Modules/Admin/Traits/MainSystemMethods.php` | В `__construct(Request $request)` шарит во view `model`, `view`, `route_path`, `request`, `sys_lang` |
| `MainUpdateMethod` | `laravel/Modules/Admin/Traits/MainUpdateMethod.php` | `edit()` и `update()`: валидация, запуск `$this->action_update`, редирект обратно на `.edit` с `?lang={$request->lang}` |
| `UpdateAction` | `laravel/Modules/Entity/Actions/Base/UpdateAction.php` | Основная логика ветвления сохранения: перевод в `translations` vs основная таблица модели |
| `list_language.blade.php` | `laravel/Modules/Admin/resources/views/list_language.blade.php` | Правый блок `.right-bar` со ссылками `?lang={{ $k }}` на страницу редактирования записи |
| `master.blade.php` | `laravel/Modules/Admin/resources/views/layouts/master.blade.php` | Выводит `.right-bar` с `list_language` только если `isset($model?->id)` |
| `Presenter` моделей | напр. `laravel/Modules/Blog/app/Model/Article/Presenter.php`, `Modules/Adverts/app/Model/Listing/Presenter.php` и др. | Eloquent-аксессоры (`getTitleAttribute`, `getDescriptionAttribute`, `getNameAttribute`), проксирующие чтение через `$this->getTransField(...)` |

---

## Сквозная цепочка (от выбора языка и отправки формы до вывода перевода)

### Шаг 1. Переключение языка на странице редактирования
- На странице редактирования (`edit`, когда у `$model` уже есть `id`) в [master.blade.php](file:///home/kanat/projects/market/laravel/Modules/Admin/resources/views/layouts/master.blade.php#L20-L24) подключается [list_language.blade.php](file:///home/kanat/projects/market/laravel/Modules/Admin/resources/views/list_language.blade.php).
- Список языков берётся из `SysLang::getAr()`. Каждая ссылка ведёт на:
  `route($route_path . '.edit', $model) . '?lang=' . $k` (например `/admin/blog/27/edit?lang=en`).
- Активным подсвечивается текущий `$lang`, либо (если `$lang` пуст) базовый язык из `env('APP_LOCALE')`.

### Шаг 2. Установка локали на входящем запросе
- При любом web-запросе (и `GET edit?lang=en`, и `PUT update`, и переходы по меню/крошкам без `?lang=`) срабатывает middleware [SetLocale::handle()](file:///home/kanat/projects/market/laravel/Modules/Admin/app/Http/Middleware/SetLocale.php), подключённое в [bootstrap/app.php](file:///home/kanat/projects/market/laravel/bootstrap/app.php#L16-L24) через `$middleware->web(append: [SetLocale::class])`:
  - Если передан `?lang=` (или `lang` в теле запроса) и такой ключ есть в `SysLang::getAr()`, сохраняет его в `session(['locale' => $lang])`.
  - Берёт `$locale = session('locale', config('app.locale'))`, вызывает `app()->setLocale($locale)` и `View::share('lang', $locale)`.
- **Важно:** в форме редактирования (например [update.blade.php](file:///home/kanat/projects/market/laravel/Modules/Blog/resources/views/admin/update.blade.php#L26)) передаётся скрытое поле:
  ```html
  <input type="hidden" name="lang" value="{{ app()->getLocale() }}">
  ```
  Оно доносит выбранный язык в `PUT`-запрос `update()`.

### Шаг 3. Отправка формы и ветвление сохранения (`UpdateAction::run()`)
- Форма шлёт `PUT` на `route($route_path . '.update', $model)` → `MainUpdateMethod::update()`:
  1. Валидирует запрос через `$this->validateRequest($request, $item->id)`.
  2. Создаёт и запускает `$this->action_update` ([UpdateAction.php](file:///home/kanat/projects/market/laravel/Modules/Entity/Actions/Base/UpdateAction.php#L24-L44)).
- Внутри `DB::transaction()` происходит выбор — сохранять перевод или основную запись:
  ```php
  $validated = $this->validator->validated();

  if (app()->getLocale() && app()->getLocale() != env('APP_LOCALE')) {
      $this->model->relTrans()->updateOrCreate(
          [
              'lang' => $this->request->lang,
              'transable_id' => $this->model->id,
          ],
          $validated
      );
  } else {
      $this->saveMain($validated);
  }
  ```
  - **Если локаль задана и отличается от базовой (`env('APP_LOCALE')`, обычно `ru`):**
    - Вызывается `$this->model->relTrans()->updateOrCreate(...)`.
    - Так как `relTrans()` — это `morphMany(Translation::class, 'transable')`, Laravel **автоматически** подставляет `transable_id` и `transable_type` (полный класс модели, например `Modules\Blog\Model\Article\Model`).
    - Запись ищется/создаётся/обновляется в таблице `translations` по `lang` + `transable_id` + `transable_type`, а в колонки таблицы записываются поля из `$validated`, разрешённые в `Translation::$fillable` (`name`, `title`, `description`, `lang`).
    - Основная таблица модели (`articles`, `listings` и т.д.) при этом **не трогается**.
  - **Иначе (базовый язык или `lang` не передан):**
    - Вызывается `$this->saveMain($validated)` → `$this->model->fill($data); $this->model->save();` — обновляется сама основная запись модели.
- После транзакции `MainUpdateMethod::update()` делает редирект обратно на страницу редактирования с сохранением выбранного языка:
  `redirect(route($this->route_path.'.edit', $item).'?lang='.$request->lang)`.

### Шаг 4. Вывод переводов (при чтении атрибутов модели)
- Все переводимые модели наследуют `ModelParent` (подключает `UniversalLogic`) и используют трейт `Presenter` с Eloquent-аксессорами для переводимых полей, например в [Blog/Article/Presenter.php](file:///home/kanat/projects/market/laravel/Modules/Blog/app/Model/Article/Presenter.php#L14-L24):
  ```php
  public function getTitleAttribute($v)
  {
      return $this->getTransField('title', $v);
  }
  ```
- Когда в шаблоне (`$model->title`, `$model->description`) или коде читается поле модели, Laravel вызывает аксессор, передавая исходное значение `$v` из основной таблицы, а аксессор делегирует в [UniversalLogic::getTransField($field, $v)](file:///home/kanat/projects/market/laravel/Modules/Entity/Traits/UniversalLogic.php#L32-L63):
  1. Берёт `$lang = app()->getLocale()`.
  2. Если текущий маршрут содержит `.create` → сразу возвращает оригинал `$v`.
  3. Если `$lang === env('APP_LOCALE')` → возвращает оригинал `$v`.
  4. Если `$this->lang == '' || $this->lang == 'ru'` (инициализируется при создании модели через `initializeUniversalLogic()` → `CurrentLang::url()`) → возвращает оригинал `$v`.
  5. Иначе делает запрос `$this->relTrans()->where('lang', $lang)->first()`:
     - если перевод найден и `$translation->{$field}` задан — возвращает переведённое значение;
     - если перевода нет (fallback) — возвращает оригинальное значение `$v` из основной таблицы.

### Важные нюансы архитектуры
- При удалении записи (например в `Adverts/Actions/Category/DeleteAction` и `Attribute/DeleteAction`) связанные переводы чистятся через `$this->model->relTrans()->delete()`.
- В `Translation::$fillable` сейчас только `['name', 'title', 'description', 'lang']` — остальные ключи из `$validated` (например `publish`) при сохранении перевода массово игнорируются Eloquent.
- Обращение к `getTransField()` делает отдельный SQL-запрос `$this->relTrans()->where('lang', $lang)->first()` на каждое поле, если переводы не кэшированы.

---

## Статические переводы модулей (`Modules/<Модуль>/lang/{ru,en}/`)

`ModuleServiceProvider` автоматически загружает переводы из `Modules/<Модуль>/lang/` под неймспейсом `<модуль>::`:
- **`Modules/Admin/lang/{ru,en}/`:**
  - `sidebar.php` — пункты левого меню (`@lang('admin::sidebar.*')`)
  - `breadcrumbs.php` — базовые подписи хлебных крошек (`@lang('admin::breadcrumbs.main')`, `aria_label`)
  - `language.php` — блок выбора языков (`title` и `names.{ru,en,kz}`)
  - `navbar.php` — верхняя панель и меню профиля (`@lang('admin::navbar.*')`)
  - `notifications.php` — заголовок ошибок валидации, `access_denied` (`WebAuth`) и flash-сообщения CRUD (`admin::notifications.*`)
  - `buttons.php` — общие кнопки (`save`, `update`, `add`, `edit`, `delete`, `delete_confirm`)
- **`Modules/Auth/lang/{ru,en}/`:**
  - `login.php` — форма входа (`login.blade.php`)
  - `messages.php` — flash-сообщения авторизации (`success_login` в `AuthController`)
  - `form.php` — лейблы, плейсхолдеры и TomSelect-подписи форм `user`, `role`, `permission`
  - `table.php` — колонки таблиц `user`, `role`, `permission`
  - `filters.php` — подписи Vue-фильтра `AdminUsersFilter.vue` (передаются пропом `:labels`)
  - `breadcrumbs.php` — заголовки и крошки (`$title_path = 'auth::breadcrumbs.{user,role,permission}'`)
- **`Modules/Blog/lang/{ru,en}/`:**
  - `breadcrumbs.php` — заголовки и крошки (`$title_path = 'blog::breadcrumbs'`)
  - `table.php` — колонки списка статей
  - `form.php` — лейблы и плейсхолдеры формы статьи
- **`Modules/Adverts/lang/{ru,en}/`:**
  - `breadcrumbs.php` — заголовки и крошки объявлений, категорий, атрибутов (`$title_path = 'adverts::breadcrumbs.*'`)
  - `table.php` — колонки таблиц `adverts`, `categories`, `attributes`
  - `filters.php` — подписи Vue-фильтра `AdminAdvertsFilter.vue` (передаются пропом `:labels`)
  - `form.php` — лейблы и плейсхолдеры форм `adverts`, `categories`, `attributes`
