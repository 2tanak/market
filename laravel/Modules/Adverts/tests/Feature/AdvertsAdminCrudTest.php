<?php

namespace Modules\Adverts\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Adverts\Model\Attribute\Model as Attribute;
use Modules\Adverts\Model\Category\Model as Category;
use Modules\Adverts\Model\Listing\Model as Listing;
use Modules\Auth\Model\Users\Model as User;
use Modules\Chat\Tests\Support\ChatTestSnapshot;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AdvertsAdminCrudTest extends TestCase
{
    private function getAdminUser(): User
    {
        return User::where('blocked', 0)->first() ?? User::firstOrFail();
    }

    private function withDatabaseRollback(callable $callback): void
    {
        $snapshot = ChatTestSnapshot::capture();
        $maxListingIdBefore = (int) DB::table('listings')->max('id');
        $maxPivotIdBefore = (int) DB::table('attribute_category')->max('id');
        $maxCategoryIdBefore = (int) DB::table('ads_categories')->max('id');
        $maxAttributeIdBefore = (int) DB::table('attributes')->max('id');

        try {
            $callback($this->getAdminUser());
        } finally {
            DB::table('listings')->where('id', '>', $maxListingIdBefore)->delete();
            DB::table('attribute_category')->where('id', '>', $maxPivotIdBefore)->delete();
            DB::table('ads_categories')->where('id', '>', $maxCategoryIdBefore)->delete();
            DB::table('attributes')->where('id', '>', $maxAttributeIdBefore)->delete();
            DB::statement('ALTER TABLE listings AUTO_INCREMENT = ' . ($maxListingIdBefore + 1));
            DB::statement('ALTER TABLE attribute_category AUTO_INCREMENT = ' . ($maxPivotIdBefore + 1));
            DB::statement('ALTER TABLE ads_categories AUTO_INCREMENT = ' . ($maxCategoryIdBefore + 1));
            DB::statement('ALTER TABLE attributes AUTO_INCREMENT = ' . ($maxAttributeIdBefore + 1));
            ChatTestSnapshot::restore($snapshot, 'adverts_test:snapshot', 'adverts-test-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    #[Test]
    public function admin_adverts_pages_form_fields_and_category_attributes_api_work_correctly(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            // Гость перенаправляется на login (middleware auth.admin)
            $this->get(route('adverts.index'))->assertRedirect(route('login'));

            $category = Category::firstOrFail();

            // Список объявлений /admin/adverts
            $indexResponse = $this->actingAs($user)->get(route('adverts.index'));
            $indexResponse->assertOk();
            $indexResponse->assertSee('Объявления');
            $indexResponse->assertSee(route('adverts.index'), false);
            $indexResponse->assertSee(route('adverts.create'), false);

            // Форма создания /admin/adverts/create со всеми полями из __form.blade.php
            $createResponse = $this->actingAs($user)->get(route('adverts.create'));
            $createResponse->assertOk();
            $createResponse->assertSee(route('adverts.store'), false);
            $createResponse->assertSee('name="title"', false);
            $createResponse->assertSee('name="ads_category_id"', false);
            $createResponse->assertSee('name="price"', false);
            $createResponse->assertSee('name="status"', false);
            $createResponse->assertSee('name="description"', false);
            $createResponse->assertSee('<div id="app">', false);
            $createResponse->assertSee('id="dynamic-attributes-root"', false);
            $createResponse->assertSee('<admin-listing-create></admin-listing-create>', false);

            // API получения атрибутов категории GET /api/categories/{category}/attributes
            Sanctum::actingAs($user);
            $this->getJson(route('api.categories.attributes', ['category' => $category->id]))
                ->assertOk()
                ->assertJsonPath('data.category_id', $category->id)
                ->assertJsonStructure([
                    'data' => [
                        'category_id',
                        'attributes' => [
                            '*' => ['id', 'name', 'slug', 'type', 'options'],
                        ],
                    ],
                ]);
        });
    }

    #[Test]
    public function admin_can_create_listing_with_properties_and_virtual_search_columns(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            $category = Category::create([
                'name' => 'Тест категория объявлений ' . uniqid(),
                'slug' => 'test-listing-cat-' . uniqid(),
                'parent_id' => null,
            ]);

            $uniqueTitle = 'Фейковое объявление CRUD ' . uniqid();
            $payload = [
                'title' => $uniqueTitle,
                'ads_category_id' => $category->id,
                'price' => 125000,
                'status' => 'active',
                'description' => 'Подробное тестовое описание объявления',
                'properties' => [
                    'rooms' => '3',
                    'year' => '2025',
                    'storage' => '256',
                    'model' => 'iPhone 16 Pro',
                    'release_form' => 'Новый',
                ],
            ];

            $this->actingAs($user)
                ->post(route('adverts.store'), $payload)
                ->assertRedirect(route('adverts.index'))
                ->assertSessionHasNoErrors();

            $created = Listing::where('title', $uniqueTitle)->first();
            $this->assertNotNull($created, 'Объявление должно быть создано в таблице listings');
            $this->assertSame((int) $user->id, (int) $created->user_id);
            $this->assertSame((int) $category->id, (int) $created->ads_category_id);
            $this->assertSame(125000, (int) $created->price);
            $this->assertSame('active', $created->status);
            $this->assertSame('Подробное тестовое описание объявления', $created->description);

            // Проверка сохранённого JSON-поля properties (MySQL JSON хранит ключи в каноническом порядке)
            $this->assertCount(5, $created->properties);
            $this->assertSame(3, $created->properties['rooms']);
            $this->assertSame(2025, $created->properties['year']);
            $this->assertSame(256, $created->properties['storage']);
            $this->assertSame('iPhone 16 Pro', $created->properties['model']);
            $this->assertSame('Новый', $created->properties['release_form']);

            // Проверка виртуальных колонок MySQL (VIRTUAL GENERATED)
            $row = DB::table('listings')
                ->select('search_rooms', 'search_year', 'search_storage', 'search_model', 'search_release_form')
                ->where('id', $created->id)
                ->first();

            $this->assertSame(3, (int) $row->search_rooms);
            $this->assertSame(2025, (int) $row->search_year);
            $this->assertSame(256, (int) $row->search_storage);
            $this->assertSame('iPhone 16 Pro', $row->search_model);
            $this->assertSame('Новый', $row->search_release_form);

            // Проверка создания с пустым description (nullable)
            $noDescTitle = 'Объявление без описания ' . uniqid();
            $this->actingAs($user)
                ->post(route('adverts.store'), [
                    'title' => $noDescTitle,
                    'ads_category_id' => $category->id,
                    'price' => 5000,
                    'status' => 'inactive',
                    'description' => '',
                ])
                ->assertRedirect(route('adverts.index'))
                ->assertSessionHasNoErrors();

            $this->assertDatabaseHas('listings', [
                'title' => $noDescTitle,
                'status' => 'inactive',
                'description' => '',
            ]);
        });
    }

    #[Test]
    public function admin_can_update_listing_properties_and_virtual_search_columns(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            $category = Category::create([
                'name' => 'Категория обновления ' . uniqid(),
                'slug' => 'upd-listing-cat-' . uniqid(),
                'parent_id' => null,
            ]);

            $listing = Listing::create([
                'user_id' => $user->id,
                'ads_category_id' => $category->id,
                'title' => 'Исходное объявление ' . uniqid(),
                'description' => 'Исходное описание',
                'price' => 100000,
                'status' => 'active',
                'properties' => [
                    'rooms' => 2,
                    'year' => 2022,
                    'storage' => 128,
                    'model' => 'Galaxy S22',
                    'release_form' => 'Б/у',
                ],
            ]);

            // Страница редактирования открывается
            $this->actingAs($user)
                ->get(route('adverts.edit', $listing))
                ->assertOk()
                ->assertSee($listing->title);

            $updatedTitle = 'Обновлённое объявление ' . uniqid();
            $this->actingAs($user)
                ->put(route('adverts.update', $listing), [
                    'title' => $updatedTitle,
                    'ads_category_id' => $category->id,
                    'price' => 189000,
                    'status' => 'sold',
                    'description' => 'Обновлённое описание товара',
                    'properties' => [
                        'rooms' => '4',
                        'year' => '2026',
                        'storage' => '512',
                        'model' => 'Galaxy S26 Ultra',
                        'release_form' => 'Запечатанный',
                    ],
                    'lang' => 'ru',
                ])
                ->assertRedirect(route('adverts.edit', $listing) . '?lang=ru')
                ->assertSessionHasNoErrors();

            $listing->refresh();
            $this->assertSame($updatedTitle, $listing->title);
            $this->assertSame(189000, (int) $listing->price);
            $this->assertSame('sold', $listing->status);
            $this->assertSame('Обновлённое описание товара', $listing->description);
            $this->assertCount(5, $listing->properties);
            $this->assertSame(4, $listing->properties['rooms']);
            $this->assertSame(2026, $listing->properties['year']);
            $this->assertSame(512, $listing->properties['storage']);
            $this->assertSame('Galaxy S26 Ultra', $listing->properties['model']);
            $this->assertSame('Запечатанный', $listing->properties['release_form']);

            // Проверка обновления виртуальных колонок MySQL
            $row = DB::table('listings')
                ->select('search_rooms', 'search_year', 'search_storage', 'search_model', 'search_release_form')
                ->where('id', $listing->id)
                ->first();

            $this->assertSame(4, (int) $row->search_rooms);
            $this->assertSame(2026, (int) $row->search_year);
            $this->assertSame(512, (int) $row->search_storage);
            $this->assertSame('Galaxy S26 Ultra', $row->search_model);
            $this->assertSame('Запечатанный', $row->search_release_form);
        });
    }

    #[Test]
    public function admin_can_delete_listing_from_database(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            $category = Category::create([
                'name' => 'Категория удаления ' . uniqid(),
                'slug' => 'del-listing-cat-' . uniqid(),
                'parent_id' => null,
            ]);

            $listing = Listing::create([
                'user_id' => $user->id,
                'ads_category_id' => $category->id,
                'title' => 'Объявление на удаление ' . uniqid(),
                'description' => 'Будет удалено',
                'price' => 55000,
                'status' => 'active',
                'properties' => ['year' => 2024],
            ]);

            $this->assertDatabaseHas('listings', ['id' => $listing->id]);

            $this->actingAs($user)
                ->delete(route('adverts.destroy', $listing))
                ->assertRedirect(route('adverts.index'));

            $this->assertDatabaseMissing('listings', ['id' => $listing->id]);
        });
    }

    #[Test]
    public function listing_validation_checks_base_fields_and_dynamic_category_properties(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            // Создаём категорию и привязываем атрибуты всех типов (text, number, integer, select) с is_required
            $category = Category::create([
                'name' => 'Категория с динамической валидацией ' . uniqid(),
                'slug' => 'dyn-val-cat-' . uniqid(),
                'parent_id' => null,
            ]);

            $attrTextReq = Attribute::create([
                'name' => 'Текстовый обязательный ' . uniqid(),
                'slug' => 'dyn_text_req_' . uniqid(),
                'type' => 'text',
            ]);
            $attrNumberOpt = Attribute::create([
                'name' => 'Числовой опциональный ' . uniqid(),
                'slug' => 'dyn_num_opt_' . uniqid(),
                'type' => 'number',
            ]);
            $attrIntReq = Attribute::create([
                'name' => 'Целочисленный обязательный ' . uniqid(),
                'slug' => 'dyn_int_req_' . uniqid(),
                'type' => 'integer',
            ]);
            $attrSelectReq = Attribute::create([
                'name' => 'Список обязательный ' . uniqid(),
                'slug' => 'dyn_sel_req_' . uniqid(),
                'type' => 'select',
                'options' => ['Красный', 'Синий', 'Чёрный'],
            ]);

            $category->attributes()->sync([
                $attrTextReq->id => ['is_required' => 1, 'sort_order' => 1],
                $attrNumberOpt->id => ['is_required' => 0, 'sort_order' => 2],
                $attrIntReq->id => ['is_required' => 1, 'sort_order' => 3],
                $attrSelectReq->id => ['is_required' => 1, 'sort_order' => 4],
            ]);

            // 1. Пустой запрос: обязательны title, ads_category_id, price, status (description — nullable)
            $this->actingAs($user)
                ->from(route('adverts.create'))
                ->post(route('adverts.store'), [])
                ->assertRedirect(route('adverts.create'))
                ->assertSessionHasErrors(['title', 'ads_category_id', 'price', 'status'])
                ->assertSessionDoesntHaveErrors(['description']);

            // 2. Невалидные базовые поля: title > 255, несуществующий ads_category_id, price < 0, неверный status, properties не массив
            $this->actingAs($user)
                ->from(route('adverts.create'))
                ->post(route('adverts.store'), [
                    'title' => str_repeat('a', 256),
                    'ads_category_id' => 999999999,
                    'price' => -10,
                    'status' => 'archived',
                    'properties' => 'not-an-array',
                ])
                ->assertRedirect(route('adverts.create'))
                ->assertSessionHasErrors(['title', 'ads_category_id', 'price', 'status', 'properties']);

            // 3. Динамическая валидация: отсутствуют обязательные характеристики (is_required = 1), опциональная не даёт ошибку
            $this->actingAs($user)
                ->from(route('adverts.create'))
                ->post(route('adverts.store'), [
                    'title' => 'Объявление без обязательных характеристик',
                    'ads_category_id' => $category->id,
                    'price' => 10000,
                    'status' => 'active',
                    'properties' => [],
                ])
                ->assertRedirect(route('adverts.create'))
                ->assertSessionHasErrors([
                    'properties.' . $attrTextReq->slug,
                    'properties.' . $attrIntReq->slug,
                    'properties.' . $attrSelectReq->slug,
                ])
                ->assertSessionDoesntHaveErrors([
                    'properties.' . $attrNumberOpt->slug,
                ]);

            // 4. Динамическая валидация: неверные типы (text > 255, number не число, integer дробь, select не из options)
            $this->actingAs($user)
                ->from(route('adverts.create'))
                ->post(route('adverts.store'), [
                    'title' => 'Объявление с неверными типами характеристик',
                    'ads_category_id' => $category->id,
                    'price' => 10000,
                    'status' => 'active',
                    'properties' => [
                        $attrTextReq->slug => str_repeat('t', 256),
                        $attrNumberOpt->slug => 'не-число',
                        $attrIntReq->slug => '12.5',
                        $attrSelectReq->slug => 'Зелёный',
                    ],
                ])
                ->assertRedirect(route('adverts.create'))
                ->assertSessionHasErrors([
                    'properties.' . $attrTextReq->slug,
                    'properties.' . $attrNumberOpt->slug,
                    'properties.' . $attrIntReq->slug,
                    'properties.' . $attrSelectReq->slug,
                ]);

            // 5. Корректные динамические характеристики проходят валидацию и сохраняются
            $validTitle = 'Валидное объявление с характеристиками ' . uniqid();
            $this->actingAs($user)
                ->post(route('adverts.store'), [
                    'title' => $validTitle,
                    'ads_category_id' => $category->id,
                    'price' => 25000,
                    'status' => 'active',
                    'description' => null,
                    'properties' => [
                        $attrTextReq->slug => 'Отличное состояние',
                        $attrNumberOpt->slug => '2.5',
                        $attrIntReq->slug => '2025',
                        $attrSelectReq->slug => 'Синий',
                    ],
                ])
                ->assertRedirect(route('adverts.index'))
                ->assertSessionHasNoErrors();

            $this->assertDatabaseHas('listings', ['title' => $validTitle]);
        });
    }
}
