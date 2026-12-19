---
name: adverts-architecture
description: Полная карта файлов, моделей, валидации, маршрутов и сквозных CRUD-цепочек админ-панели модуля Adverts (объявления listings, категории ads_categories, атрибуты attributes) проекта market. Используй при любых задачах, доработках и тестировании модуля Adverts.
---

# Архитектура модуля `Adverts`

## Карта файлов и короткие алиасы

| Короткий алиас | Точный путь от корня проекта (`market/`) | Назначение |
| :--- | :--- | :--- |
| `Admin AdvertsController` | `laravel/Modules/Adverts/app/Http/Controllers/Admin/AdvertsController.php` | Базовый админский CRUD-контроллер объявлений (`use MainCrudMethod`, экшены `Entity\Actions\Base\UpdateAction` / `DeleteAction`, `AdvertsValidation`) |
| `NedvijimostController` | `laravel/Modules/Adverts/app/Http/Controllers/Admin/Extends/Controllers/NedvijimostController.php` | Контроллер недвижимости (`extends AdvertsController`, `action_create` / `action_update` = `Nedvijimost\UpdateAction`, `action_delete` = `Nedvijimost\DeleteAction`, `NedvijimostValidation`, плюс `destroyRoom`) |
| `AdvertCategoryDispatch` | `laravel/Modules/Adverts/app/Http/Middleware/AdvertCategoryDispatch.php` | Middleware на `adverts`: при смене категории `3 → другая` проверяет `$advert->hasCategoryDependencies()` (`features`/`children`) и блокирует смену; по актуальному `ads_category_id` подменяет контроллер (`3 => NedvijimostController`) без HTTP-редиректа |
| `CategoryController` | `laravel/Modules/Adverts/app/Http/Controllers/Admin/CategoryController.php` | Админский CRUD-контроллер категорий `ads_categories` (`use MainCrudMethod`) |
| `Public CategoryController` | `laravel/Modules/Adverts/app/Http/Controllers/Public/CategoryController.php` | Публичный контроллер категорий (`categories()` → `adverts::public.category`) |
| `Public ListingController` | `laravel/Modules/Adverts/app/Http/Controllers/Public/ListingController.php` | Публичный контроллер детального просмотра объявления (`show(Listing $listing)` → `adverts::public.advert-single`) |
| `CategoryUpdateAction` | `laravel/Modules/Adverts/app/Http/Controllers/Admin/Extends/Action/CategoryUpdateAction.php` | Расширение `Actions\Category\UpdateAction`: синхронизация `attribute_ids` в `attribute_category` |
| `CategoryValidation` | `laravel/Modules/Adverts/app/Validations/CategoryValidation.php` | Правила валидации формы категорий (`name`, `slug` nullable/`alpha_dash`/`unique`, `parent_id` с `notIn($id)`, `attribute_ids.*` `distinct`) |
| `Category UpdateAction` | `laravel/Modules/Adverts/app/Actions/Category/UpdateAction.php` | Базовое сохранение/обновление `ads_categories`, автогенерация уникального `slug` и `relTrans` |
| `Category DeleteAction` | `laravel/Modules/Adverts/app/Actions/Category/DeleteAction.php` | Удаление категории и её переводов `relTrans` |
| `categories views` | `laravel/Modules/Adverts/resources/views/admin/categories/` | Шаблоны CRUD категорий (`index`, `create`, `update`, `__form`) |
| `AttributeController` | `laravel/Modules/Adverts/app/Http/Controllers/Admin/AttributeController.php` | Админский CRUD-контроллер атрибутов `attributes` (`use MainCrudMethod`) |
| `AttributeValidation` | `laravel/Modules/Adverts/app/Validations/AttributeValidation.php` | Правила валидации формы атрибутов (`name`, `slug` nullable/`alpha_dash`/`max:100`/`unique`, `type`, `options` requiredIf для `select`/`checkbox`, `options.*` `distinct`, `categories.*`) |
| `Attribute UpdateAction` | `laravel/Modules/Adverts/app/Actions/Attribute/UpdateAction.php` | Сохранение/обновление `attributes`, нормализация `options`, автогенерация `slug` и `sync` категорий |
| `Attribute DeleteAction` | `laravel/Modules/Adverts/app/Actions/Attribute/DeleteAction.php` | Отвязка категорий (`detach`), удаление переводов `relTrans` и атрибута |
| `attributes views` | `laravel/Modules/Adverts/resources/views/admin/attributes/` | Шаблоны CRUD атрибутов (`index`, `create`, `update`, `__form`) |
| `AdvertsController` | `laravel/Modules/Adverts/app/Http/Controllers/AdvertsController.php` | Базовый ресурсный контроллер (API v1 stub) |
| `Listing Model` | `laravel/Modules/Adverts/app/Model/Listing/Model.php` | Модель таблицы `listings` (`parent`, `children`, `roomType`, `rooms`, `category`, `user`, `files`, `features`, `relTrans`) |
| `RoomType Model` | `laravel/Modules/Adverts/app/Model/RoomType/Model.php` | Модель справочника типов размещения `room_types` (`listings`) |
| `ListingRoom Model` | `laravel/Modules/Adverts/app/Model/ListingRoom/Model.php` | Модель комнат `listing_rooms` (`listing` через `listing_id`, `files`) |
| `RoomTypesSeeder` | `laravel/Modules/Adverts/database/seeders/RoomTypesSeeder.php` | Сидер справочника `room_types`, дочерних `listings` (`parent_id`) и комнат `listing_rooms` для недвижимости (`ads_category_id = 3`) |
| `FeatureCategory Model` | `laravel/Modules/Adverts/app/Model/FeatureCategory/Model.php` | Модель категорий удобств `feature_categories` (`features`) |
| `Feature Model` | `laravel/Modules/Adverts/app/Model/Feature/Model.php` | Модель удобств `features` (`category`, `listings` через `feature_listing`) |
| `Listing Filter` | `laravel/Modules/Adverts/app/Model/Listing/Filter.php` | Фильтрация `listings` по `status` и `ads_category_id` |
| `Listing Presenter` | `laravel/Modules/Adverts/app/Model/Listing/Presenter.php` | Трейт представления: мультиязычные `title`/`description`, хелперы формы (`getCategories`, `getSelectedCategory`, `isRealEstateCategory`, `getStatuses`, `getSelectedStatus`, `getFeatureCategories`, `getSelectedFeatures`, `hasFeature`, `getRoomTypesList`, `getFormPropertyTypes`) |
| `Category Model` | `laravel/Modules/Adverts/app/Model/Category/Model.php` | Модель таблицы `ads_categories` (`parent`, `children`, `listings`, `attributes`) |
| `Attribute Model` | `laravel/Modules/Adverts/app/Model/Attribute/Model.php` | Модель таблицы `attributes` (`categories` через `attribute_category`) |
| `AdvertsValidation` | `laravel/Modules/Adverts/app/Validations/AdvertsValidation.php` | Базовые универсальные правила объявления (`title`, `ads_category_id`, `price`, `status`, `description`, `image` — главная картинка/аватар `nullable\|image\|mimes:jpeg,png,jpg,webp\|min:5\|max:5120`, `properties`) + динамическая валидация `properties.{slug}` по `attribute_category.is_required` и `type` |
| `NedvijimostValidation` | `laravel/Modules/Adverts/app/Validations/NedvijimostValidation.php` | Валидация недвижимости (`extends AdvertsValidation`): `room_type_id`, `features`/`features.*`, опциональный массив дочерних объявлений `property_types` (`id`, `room_type_id`, `title`, `description`, `price`) + вложенные `rooms` для категории `id=3` |
| `Nedvijimost UpdateAction` | `laravel/Modules/Adverts/app/Http/Controllers/Admin/Extends/Action/Nedvijimost/UpdateAction.php` | Экшен недвижимости (`extends Entity\Actions\Base\UpdateAction`): в `afterSave()` синхронизирует `features`, для каждого дочернего `Listing` подставляет его `slider_images`/`existing_slider_images` в `$request` (в `try/finally`) и вызывает `parent::saveMain($childData, $childModel)` (автоматом работают `relTrans` и `ListingSaving → SliderListener`), а комнаты сохраняет через `ListingRoom::upsert` |
| `Nedvijimost DeleteAction` | `laravel/Modules/Adverts/app/Http/Controllers/Admin/Extends/Action/Nedvijimost/DeleteAction.php` | Экшен удаления недвижимости (`extends AdvertDeleteAction`): `run()` рекурсивно удаляет `children` (чтобы чистились их полиморфные `files` и `relTrans`), отвязывает `features()` при наличии и вызывает `parent::run()` |
| `Adverts DeleteAction` | `laravel/Modules/Adverts/app/Http/Controllers/Admin/Extends/Action/AdvertDeleteAction.php` | Экшен удаления объявления (`extends Entity\Actions\Base\DeleteAction`): очистка `files`, `relTrans` и удаление записи из `listings` |
| `Adverts RouteServiceProvider` | `laravel/Modules/Adverts/app/Providers/RouteServiceProvider.php` | Привязка `Route::model('advert' | 'nedvijimost' | 'category' | 'attribute', ...)` и регистрация маршрутов |
| `Adverts web routes` | `laravel/Modules/Adverts/routes/web.php` | Админские маршруты `adverts` (с middleware `AdvertCategoryDispatch`), `nedvijimost` (+ `DELETE nedvijimost/rooms/{room}`), `categories`, `attributes` под `/admin` |
| `Adverts api routes` | `laravel/Modules/Adverts/routes/api.php` | API-маршруты модуля (`GET /api/categories/{category}/attributes` и v1 resource) |
| `CategoryAttributesController` | `laravel/Modules/Adverts/app/Http/Controllers/Api/CategoryAttributesController.php` | API JSON-контроллер: возвращает динамические атрибуты выбранной категории для Vue-формы |
| `AdminListingCreate.vue` | `laravel/Modules/Adverts/resources/assets/js/componets/AdminListingCreate.vue` | Vue 3 SFC-компонент динамических полей `properties[slug]` по `type` атрибута |
| `AdminPropertyRooms.vue` | `laravel/Modules/Adverts/resources/assets/js/componets/AdminPropertyRooms.vue` | Vue 3 SFC-компонент: ссылки «+ Создать тип жилья и комнаты» и «Сохранённые типы (N)» в форме, модалка по центру экрана для создания/редактирования 1 типа с любым числом комнат (1 комната по умолчанию), hidden-инпуты `name="property_types[...]"` (стили в `sass/public/nedvijimost/roms.scss`) |
| `features.vue` | `laravel/Modules/Adverts/resources/assets/js/componets/features.vue` | Vue 3 SFC-компонент удобств и оснащения (`<admin-features>`): ссылки «+ Удобства и оснащение» и «Сохранённые удобства (N)», модалка выбора чекбоксов и модалка сохранённых удобств, hidden-инпуты `name="features[]"` |
| `AdminAdvertsFilter.vue` | `laravel/Modules/Adverts/resources/assets/js/componets/AdminAdvertsFilter.vue` | Vue 3 SFC-компонент живого поиска и фильтрации по категории на странице списка объявлений |
| `adverts app.js` | `laravel/Modules/Adverts/resources/assets/js/app.js` | Точка входа Vite: регистрация `admin-listing-create`, `admin-adverts-filter`, `admin-property-rooms`, `admin-features` и монтирование на `#app` |
| `adverts index.blade.php` | `laravel/Modules/Adverts/resources/views/admin/adverts/index.blade.php` | Таблица объявлений с пагинацией и меню действий |
| `adverts update.blade.php` | `laravel/Modules/Adverts/resources/views/admin/adverts/update.blade.php` | Шаблон создания/редактирования объявления |
| `adverts __form.blade.php` | `laravel/Modules/Adverts/resources/views/admin/adverts/__form.blade.php` | Поля формы (`title`, `@include('adverts::admin.components.categories.categories')`, `<admin-property-rooms>` и `<admin-features>` внутри `#app`, `price`, `status`, `description`, главная картинка `@include('admin::components.image', ['model' => $model])` + `scropper`/`avatar_scopper.js`, `@include('admin::components.slider', ['model' => $model])`) |
| `adverts categories component` | `laravel/Modules/Adverts/resources/views/admin/components/categories/categories.blade.php` | Сворачиваемый аккордеон «Категории» (по умолчанию скрыт, раскрывается по клику на светло-серую строку с галочкой слева): `<select id="ads_category_id">`, лоадер, `<admin-listing-create>` и ошибки `properties.*` |
| `sidebar.blade.php` | `laravel/Modules/Admin/resources/views/__block/sidebar.blade.php` | Боковое меню админ-панели со ссылкой `route('adverts.index')` |

## Сквозные цепочки (End-to-End Flows)

### 1. Просмотр и живой поиск списка объявлений в админке
- `Шаблон (sidebar.blade.php → adverts::admin.adverts.index):` клик «Объявления → Список» → `{{ route('adverts.index') }}`; сверху смонтирован `<div id="app"><admin-adverts-filter></div>`, ниже — `<div id="adverts-list-container">` с Blade-таблицей и пагинацией
- `Frontend (AdminAdvertsFilter.vue):` при выборе категории (`ads_category_id`), вводе текста (`q`, debounce 300 мс) или клике по пагинации делает `axios.get('/admin/adverts', { params })`, вырезает `#adverts-list-container` через `DOMParser`, обновляет DOM и URL (`history.replaceState`)
- `Route (Modules/Adverts/routes/web.php):` `GET /admin/adverts` (`middleware: web, auth.admin`) → `Modules\Adverts\Http\Controllers\Admin\AdvertsController@index` (`MainListMethod::index`)
- `Backend (Controller / Model):` `Listing\Model::filter($request)->latest()->paginate(...)->withQueryString()` с фильтрацией по `status`, `ads_category_id` и `q` (`title`/`description`) в `Listing\Filter`
- `Отклик / UI:` рендер `adverts::admin.adverts.index` в layout `admin::layouts.master` с выводом названия, категории (`$i->category?->name`), цены, описания, даты и `partials.custom-pagination`

### 2. Создание объявления
- `Шаблон (adverts::admin.index → adverts::admin.update):` клик «добавить» (`GET /admin/adverts/create`) → отправка формы `POST {{ route('adverts.store') }}` из `__form.blade.php`
- `Route (Modules/Adverts/routes/web.php):` `POST /admin/adverts` (`auth.admin`) → `Admin\AdvertsController@store` (`MainCreateMethod::store`)
- `Backend (Validation / Action):` `AdvertsValidation` проверяет `ads_category_id`, `title`, `description`, `price`, `status` → `Modules\Adverts\Actions\UpdateAction::run()` подставляет `user_id` текущего пользователя, дефолтный `status = 'active'` и сохраняет запись в `listings` в транзакции
- `Отклик / UI:` редирект на `route('adverts.index')` с flash-уведомлением `session('success')`
- `Тесты:` `make check_listing` → `laravel/Modules/Adverts/tests/Feature/AdvertsAdminCrudTest.php` (CRUD + JSON `properties` + виртуальные колонки `search_*` + динамическая валидация + откат БД через `ChatTestSnapshot`); `make check_advert_avatar` → `laravel/Modules/Adverts/tests/Feature/AdvertAvatarCrudTest.php` (CRUD родительского объявления с главной картинкой `image` → `AvatarServiceProvider` / `ListingSaving` → `AvatarImageListener` → `files` с `description = 'avatar'` и файлы на диске `public/uploads/YYYY/MM/avatar`); `make check_features_advert` → `laravel/Modules/Adverts/tests/Feature/AdvertFeaturesCrudTest.php` (сохранение, обновление, очистка, удаление и валидация `features` в `feature_listing` с откатом БД)

### 3. Редактирование объявления
- `Шаблон (adverts::admin.index → adverts::admin.update):` клик «Изменить» (`GET /admin/adverts/{advert}/edit`) → отправка формы `PUT {{ route('adverts.update', $model) }}`
- `Route (Modules/Adverts/routes/web.php):` `PUT /admin/adverts/{advert}` (`auth.admin`, `Route::model('advert', Listing\Model::class)`) → `Admin\AdvertsController@update` (`MainUpdateMethod::update`)
- `Backend (Validation / Action):` `AdvertsValidation` валидирует входные поля → `Modules\Adverts\Actions\UpdateAction::run()` обновляет `listings` (или `relTrans` при альтернативной локали)
- `Отклик / UI:` редирект на `route('adverts.edit', $item)` с flash-уведомлением `session('success')`

### 4. Удаление объявления
- `Шаблон (adverts::admin.index):` отправка формы `DELETE {{ route('adverts.destroy', $i) }}` из выпадающего меню `.action-menu`
- `Route (Modules/Adverts/routes/web.php):` `DELETE /admin/adverts/{advert}` (`auth.admin`, `Route::model('advert', Listing\Model::class)`) → `Admin\AdvertsController@destroy` (`MainDeleteMethod::destroy`)
- `Backend (Action):` `Modules\Adverts\Actions\DeleteAction::run()` очищает связанные `files` и `relTrans`, удаляет запись из `listings`
- `Отклик / UI:` редирект на `route('adverts.index')` с flash-уведомлением `session('success')`
- `Тесты:` `make check_listing` → `laravel/Modules/Adverts/tests/Feature/AdvertsAdminCrudTest.php` (CRUD + JSON `properties` + виртуальные колонки `search_*` + динамическая валидация + откат БД через `ChatTestSnapshot`); `make check_advert_avatar` → `laravel/Modules/Adverts/tests/Feature/AdvertAvatarCrudTest.php` (CRUD родительского объявления с главной картинкой `image` → `AvatarServiceProvider` / `ListingSaving` → `AvatarImageListener` → `files` с `description = 'avatar'` и файлы на диске `public/uploads/YYYY/MM/avatar`); `make check_features_advert` → `laravel/Modules/Adverts/tests/Feature/AdvertFeaturesCrudTest.php` (сохранение, обновление, очистка, удаление и валидация `features` в `feature_listing` с откатом БД)

### 5. Цепочка `adverts-nedvijimost` (диспетчеризация недвижимости и сохранение дочерних `listings` + `listing_rooms`)
- `Шаблон (__form.blade.php):` блок `#real-estate-property-rooms-block` (видим при `ads_category_id == 3`, переключается по `category-changed`) рендерит `<admin-property-rooms :model-value="$model->getFormPropertyTypes()" :room-types="$model->getRoomTypesList()">` внутри общей формы `POST /admin/adverts` или `PUT /admin/adverts/{advert}`
- `Frontend (AdminPropertyRooms.vue):` модалка с полями `room_type_id`, `title`, `description`, `price` и вложенными `rooms` (`name`, `num`, `persons`, `price`) генерирует скрытые поля `property_types[i][...]`
- `Route + Middleware (Modules/Adverts/routes/web.php):` единый ресурс `Route::resource('adverts', AdvertsController::class)->middleware(AdvertCategoryDispatch::class)` + прямой ресурс `Route::resource('nedvijimost', NedvijimostController::class)` (`Route::model('nedvijimost', Listing\Model::class)`). Middleware `AdvertCategoryDispatch` по `$categoryId = (int) ($request->input('ads_category_id') ?: $advert?->ads_category_id)` для `3 => NedvijimostController::class` подменяет контроллер маршрута без HTTP-редиректа
- `Backend (NedvijimostController → NedvijimostValidation → Nedvijimost\UpdateAction):` `NedvijimostValidation` валидирует базовые поля, `features.*` и (если передан `property_types`) дочерние объявления + `rooms` → базовый `Entity\Actions\Base\UpdateAction::run()` в транзакции сохраняет родителя через `saveMain()` и вызывает `afterSave()` → `Nedvijimost\UpdateAction::afterSave()` синхронизирует `features()`, сохраняет дочерние `listings` (`parent_id`) через `parent::saveMain($childData, $childModel)` (с поддержкой `relTrans`) и комнаты через `ListingRoom::upsert` (`listing_id`)
- `Отклик / UI:` при создании редирект на `route('adverts.index')`, при редактировании — на `route('adverts.edit', $item)`, при ошибке валидации — возврат с `old('property_types')` и восстановлением через `Listing\Presenter::getFormPropertyTypes()`
- `Тесты:` `make adverts_rooms` (`create_adverts_rooms`, `update_adverts_rooms`, `update_child_advert`, `update_room`, `delete_child_adverts`, `delete_room`), `make check_child_clider` (`create_child_advert_clider`, `update_child_adverts_slider`, `check_update_child_two_adverts_slider`, `delete_child_saved_slider_image`, `delete_child_temp_slider_image`, `delete_child_with_files_and_rooms`, `delete_parent_with_children_files_and_rooms`, `check_vue_child_slider`), `ChildListingValidationTest.php`, `make check_nedvijimost` → `NedvijimostDispatchAndValidationTest.php`

### 6. Динамическая подгрузка полей `properties` по выбранной категории
- `Шаблон (__form.blade.php):` `<div id="app">`, `<select id="ads_category_id" onchange="window.dispatchEvent(new CustomEvent('category-changed', {detail: this.value}))">`, лоадер `#dynamic-attributes-loader` и контейнер `#dynamic-attributes-root` (`data-saved`, `data-errors`) с `<admin-listing-create>`
- `Frontend (app.js / AdminListingCreate.vue):` `app.mount('#app')` → при `onMounted` (если выбрана категория в `#ads_category_id`) или событии `category-changed` включает `#dynamic-attributes-loader`, вызывает `axios.get('/api/categories/' + categoryId + '/attributes')` с Bearer-токеном `window.apiToken`, скрывает лоадер в `finally` (с защитой от гонки запросов)
- `Route (Modules/Adverts/routes/api.php):` `GET /api/categories/{category}/attributes` (`auth:sanctum`, `api.categories.attributes`) → `CategoryAttributesController@attributes`
- `Backend (Controller / Model):` `Category::with('attributes')->findOrFail($category)` через pivot `attribute_category`
- `Отклик / UI:` JSON `{ data: { category_id, attributes: [{ id, name, slug, type, options }] } }` → компонент рендерит инпуты `name="properties[slug]"` в зависимости от `type` (`select`, `number`/`integer`, `checkbox`, `text`) и подставляет сохранённые значения/ошибки валидации

### 6. CRUD категорий объявлений в админке
- `Шаблон (sidebar.blade.php → adverts::admin.categories.*):` ссылка «Объявления → Категории» (`route('categories.index')`), список категорий (`index.blade.php`), форма создания/редактирования (`update.blade.php` с `TomSelect` + `__form.blade.php`: `name`, `slug`, `parent_id`, мультиселект `attribute_ids[]` через `@include('admin::components.select')` с опциями из `$model->get_attr()` в `Category\Presenter`)
- `Route (Modules/Adverts/routes/web.php):` `Route::resource('categories', CategoryController::class)` под `/admin` (`auth.admin`, `Route::model('category', Category\Model::class)`)
- `Backend (Controller / Validation / Action):` `Admin\CategoryController` (`MainCrudMethod`) → `CategoryValidation` → `Http\Controllers\Admin\Extends\Action\CategoryUpdateAction` (наследник `Actions\Category\UpdateAction`, вызывает `parent::run()` и `$this->model->attributes()->sync($this->request->attribute_ids)`) / `Category\DeleteAction` (`attributes()->detach()`)
- `Отклик / UI:` рендер `adverts::admin.categories.index` с пагинацией или редирект с flash-уведомлением `session('success')`
- `Тесты:` `make check_category` → `laravel/Modules/Adverts/tests/Feature/CategoriesAdminCrudTest.php` (CRUD + синхронизация `attribute_category` + валидация + откат БД через `ChatTestSnapshot`)

### 7. CRUD атрибутов объявлений в админке
- `Шаблон (sidebar.blade.php → adverts::admin.attributes.*):` ссылка «Объявления → Атрибуты» (`route('attributes.index')`), список атрибутов (`index.blade.php`), форма создания/редактирования (`update.blade.php` со скриптом добавления/удаления строк `options[]` + `__form.blade.php`: `name`, `<select name="slug">` со значениями из `Attribute\Model::DEFAULT_SLUGS`, `type`, динамические поля `options[]` для `select`)
- `Route (Modules/Adverts/routes/web.php):` `Route::resource('attributes', AttributeController::class)` под `/admin` (`auth.admin`, `Route::model('attribute', Attribute\Model::class)`)
- `Backend (Controller / Validation / Action / Model):` `AttributeController` (`MainCrudMethod`) → `AttributeValidation` → `Attribute\UpdateAction` (автогенерация/транслитерация уникального `slug`, очистка `options` для `select`) → мутаторы `Attribute\Model::setSlugAttribute` (транслитерация кириллического `slug` в латиницу через `Str::slug(..., '_')`) и `setOptionsAttribute` (гарантирует хранение валидного JSON `JSON_UNESCAPED_UNICODE` или `null`) / `Attribute\DeleteAction`
- `Отклик / UI:` рендер `adverts::admin.attributes.index` с пагинацией или редирект с flash-уведомлением `session('success')`
- `Тесты:` `make check_attribute` → `laravel/Modules/Adverts/tests/Feature/AttributesAdminCrudTest.php` (CRUD + валидация + откат БД через `ChatTestSnapshot`)

### 8. Публичная страница категории (выборка объявлений по `slug`)
- `Route (Modules/Adverts/routes/web.php):` `GET /categories/{cat:slug}` (`adverts.category`, публичный без `auth.admin`) → `Modules\Adverts\Http\Controllers\Public\CategoryController@categories` (параметр назван `cat`, чтобы не конфликтовать с явной привязкой `Route::model('category', ...)` по `id` в `RouteServiceProvider`)
- `Backend (Controller / Model):` неявная привязка `Category $cat` по `slug` → `Listing::filter($request)->where('ads_category_id', $cat->id)->whereNull('parent_id')->with(['files' => fn ($q) => $q->where('description', 'avatar'), 'children.files' => fn ($q) => $q->where('description', 'slider')])->latest()->paginate(20)->withQueryString()` (только родительские объявления с главной картинкой и слайдерами дочерних)
- `Отклик / UI:` рендер `adverts::public.category` ([category.blade.php](file:///home/kanat/projects/market/laravel/Modules/Adverts/resources/views/public/category.blade.php)) со стилями [category-list.scss](file:///home/kanat/projects/market/laravel/Modules/Adverts/resources/assets/sass/public/category-list.scss) и [category-slider.scss](file:///home/kanat/projects/market/laravel/Modules/Adverts/resources/assets/sass/public/category-slider.scss) и скриптом [category-slider.js](file:///home/kanat/projects/market/laravel/Modules/Adverts/resources/assets/js/public/category-slider.js) (`Swiper` с `Navigation` + `Pagination` и ленивой инициализацией через `IntersectionObserver` для мини-окошек дочерних объявлений внутри окна главного фото `avatar`) и пагинацией `partials.custom-pagination`

### 9. Публичная страница детального просмотра объявления
- `Шаблон (adverts::public.category):` клик по превью или заголовку карточки объявления → `{{ route('advert', $item) }}`
- `Route (Modules/Adverts/routes/web.php):` `GET /advert/{listing}` (`advert`, публичный без `auth.admin`, неявная привязка по `id`; параметр назван `listing`, чтобы не пересекаться с явным биндером `Route::model('advert', ...)`) → `Modules\Adverts\Http\Controllers\Public\ListingController@show`
- `Backend (Controller / Model):` неявная привязка `Listing $listing` → догрузка связей `category.attributes`, `user`, `files`, `features.category`, `children.roomType`, `children.rooms`, `children.files`, группировка удобств по категориям `$groupedFeatures`, сборка карты названий атрибутов `$attributeLabels` (`Attribute::DEFAULT_SLUGS` + атрибуты категории), хлебных крошек `$ar_bread`, а также `$title` и `$description` для `<head>`
- `Отклик / UI:` рендер `adverts::public.advert-single` ([advert-single.blade.php](file:///home/kanat/projects/market/laravel/Modules/Adverts/resources/views/public/advert-single.blade.php), стили в `resources/assets/sass/public/advert.scss` и `resources/assets/sass/public/nedvijimost/nedvijimost.scss`) с динамическим выводом всех данных объявления: заголовок, ID, статус (из `Listing\Presenter::getStatuses()`), цена, галерея/файлы, характеристики (`properties`), описание, типы размещения и комнаты (`propertyTypes` + `rooms`), удобства по категориям (`$groupedFeatures`), карточка арендодателя (ФИО, телефон с раскрытием, ссылка в чат) и кнопка возврата в категорию; формы заявок и отзывов рендерятся только при наличии соответствующих маршрутов (`adverts.inquiry`, `adverts.reviews.store`)

## Паттерны и закономерности модуля `Adverts`

- **Модели (`Modules\Adverts\Model\<Entity>\`):** каждая сущность оформляется папкой с 3 файлами — `Model.php` (наследует `Modules\Entity\ModelParent`, подключает `use Presenter;`, указывает `protected $filter_class = Filter::class;`), `Filter.php` (наследует `Modules\Entity\Services\ModelFilter`), `Presenter.php` (трейт с `getTransField(...)` и хелперами).
- **Контроллеры (`Modules\Adverts\Http\Controllers\`):**
  - `Admin\*Controller` — админский CRUD через `use MainCrudMethod`.
  - `Api\*Controller` — JSON API-контроллеры (`extends App\Http\Controllers\Controller`).
  - `Public\*Controller` — публичные контроллеры (`extends App\Http\Controllers\Controller`), выборки списков через `Model::filter($request)->...->latest()->paginate(20)`.
- **Привязка моделей в маршрутах:** в `RouteServiceProvider::boot()` зарегистрированы явные биндеры `Route::model('advert' | 'category' | 'attribute', ...)` по `id`. Для публичных маршрутов с неявной привязкой по `slug` использовать отдельное имя параметра (например, `{cat:slug}`), чтобы явный биндер `category` не перехватывал запрос.
- **Шаблоны (`resources/views/`):**
  - `admin/` — `@extends('admin::layouts.master')`.
  - `public/` — `<x-adverts::layouts.master>`.
  - Пагинация везде выводится через `{{ $items->links('partials.custom-pagination') }}`.
