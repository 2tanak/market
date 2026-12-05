<?php

namespace Modules\Adverts\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Modules\Adverts\Model\Attribute\Model as Attribute;
use Modules\Adverts\Model\Category\Model as Category;
use Modules\Auth\Model\Users\Model as User;
use Modules\Chat\Tests\Support\ChatTestSnapshot;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CategoriesAdminCrudTest extends TestCase
{
    private function getAdminUser(): User
    {
        return User::where('blocked', 0)->first() ?? User::firstOrFail();
    }

    private function withDatabaseRollback(callable $callback): void
    {
        $snapshot = ChatTestSnapshot::capture();
        $maxCategoryIdBefore = (int) DB::table('ads_categories')->max('id');
        $maxPivotIdBefore = (int) DB::table('attribute_category')->max('id');
        $maxAttributeIdBefore = (int) DB::table('attributes')->max('id');

        try {
            $callback($this->getAdminUser());
        } finally {
            DB::table('attribute_category')->where('id', '>', $maxPivotIdBefore)->delete();
            DB::table('ads_categories')->where('id', '>', $maxCategoryIdBefore)->delete();
            DB::table('attributes')->where('id', '>', $maxAttributeIdBefore)->delete();
            DB::statement('ALTER TABLE attribute_category AUTO_INCREMENT = ' . ($maxPivotIdBefore + 1));
            DB::statement('ALTER TABLE ads_categories AUTO_INCREMENT = ' . ($maxCategoryIdBefore + 1));
            DB::statement('ALTER TABLE attributes AUTO_INCREMENT = ' . ($maxAttributeIdBefore + 1));
            ChatTestSnapshot::restore($snapshot, 'categories_test:snapshot', 'categories-test-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    #[Test]
    public function admin_categories_pages_and_form_fields_render_correctly(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            // Гость перенаправляется на login (middleware auth.admin)
            $this->get(route('categories.index'))->assertRedirect(route('login'));

            $parentCategory = Category::firstOrFail();
            $attribute = Attribute::firstOrFail();

            // Список категорий /admin/categories и ссылка в sidebar
            $indexResponse = $this->actingAs($user)->get(route('categories.index'));
            $indexResponse->assertOk();
            $indexResponse->assertSee('Категории');
            $indexResponse->assertSee(route('categories.index'), false);
            $indexResponse->assertSee(route('categories.create'), false);
            $indexResponse->assertSee($parentCategory->name);

            // Форма создания /admin/categories/create с полями из __form.blade.php
            $createResponse = $this->actingAs($user)->get(route('categories.create'));
            $createResponse->assertOk();
            $createResponse->assertSee(route('categories.store'), false);
            $createResponse->assertSee('name="name"', false);
            $createResponse->assertSee('name="slug"', false);
            $createResponse->assertSee('name="parent_id"', false);
            $createResponse->assertSee('name="attribute_ids[]"', false);
            $createResponse->assertSee('multiple', false);
            $createResponse->assertSee($attribute->name);
        });
    }

    #[Test]
    public function admin_can_create_category_from_form_fields_and_sync_attributes(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            $parentCategory = Category::firstOrFail();
            $attr1 = Attribute::create([
                'name' => 'Фейк атрибут 1 ' . uniqid(),
                'slug' => 'fake_cat_attr_1_' . uniqid(),
                'type' => 'text',
            ]);
            $attr2 = Attribute::create([
                'name' => 'Фейк атрибут 2 ' . uniqid(),
                'slug' => 'fake_cat_attr_2_' . uniqid(),
                'type' => 'integer',
            ]);

            // 1. Создание категории с пустым slug (автогенерация из name), parent_id и attribute_ids[]
            $uniqueName = 'Смартфоны CRUD ' . uniqid();
            $this->actingAs($user)->post(route('categories.store'), [
                'name' => $uniqueName,
                'slug' => '',
                'parent_id' => $parentCategory->id,
                'attribute_ids' => [$attr1->id, $attr2->id],
            ])->assertRedirect(route('categories.index'))
                ->assertSessionHasNoErrors();

            $created = Category::where('name', $uniqueName)->first();
            $this->assertNotNull($created, 'Категория должна быть создана в таблице ads_categories');
            $this->assertNotEmpty($created->slug);
            $this->assertSame((int) $parentCategory->id, (int) $created->parent_id);

            $this->assertDatabaseHas('attribute_category', [
                'ads_category_id' => $created->id,
                'attribute_id' => $attr1->id,
            ]);
            $this->assertDatabaseHas('attribute_category', [
                'ads_category_id' => $created->id,
                'attribute_id' => $attr2->id,
            ]);

            // 2. Создание корневой категории с явным slug и без атрибутов
            $explicitSlug = 'explicit-cat-' . uniqid();
            $explicitName = 'Ноутбуки CRUD ' . uniqid();
            $this->actingAs($user)->post(route('categories.store'), [
                'name' => $explicitName,
                'slug' => $explicitSlug,
                'parent_id' => '',
                'attribute_ids' => [],
            ])->assertRedirect(route('categories.index'))
                ->assertSessionHasNoErrors();

            $this->assertDatabaseHas('ads_categories', [
                'name' => $explicitName,
                'slug' => $explicitSlug,
                'parent_id' => null,
            ]);
        });
    }

    #[Test]
    public function admin_can_update_category_and_resync_attributes_in_database(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            $parentCategory = Category::firstOrFail();
            $attr1 = Attribute::create([
                'name' => 'Атрибут для обновления 1 ' . uniqid(),
                'slug' => 'upd_cat_attr_1_' . uniqid(),
                'type' => 'text',
            ]);
            $attr2 = Attribute::create([
                'name' => 'Атрибут для обновления 2 ' . uniqid(),
                'slug' => 'upd_cat_attr_2_' . uniqid(),
                'type' => 'integer',
            ]);

            $initialSlug = 'cat-update-' . uniqid();
            $category = Category::create([
                'name' => 'Исходная категория ' . uniqid(),
                'slug' => $initialSlug,
                'parent_id' => $parentCategory->id,
            ]);
            $category->attributes()->sync([$attr1->id]);

            // Страница редактирования открывается
            $editResponse = $this->actingAs($user)->get(route('categories.edit', $category));
            $editResponse->assertOk();
            $editResponse->assertSee($category->name);
            $editResponse->assertSee('selected', false);

            // 1. Обновление с тем же slug (Rule::unique()->ignore($id)) и заменой attribute_ids на [$attr2->id]
            $sameSlugName = 'Обновлено с тем же slug ' . uniqid();
            $this->actingAs($user)->put(route('categories.update', $category), [
                'name' => $sameSlugName,
                'slug' => $initialSlug,
                'parent_id' => $parentCategory->id,
                'attribute_ids' => [$attr2->id],
                'lang' => 'ru',
            ])->assertRedirect(route('categories.edit', $category) . '?lang=ru')
                ->assertSessionHasNoErrors();

            $category->refresh();
            $this->assertSame($sameSlugName, $category->name);
            $this->assertSame($initialSlug, $category->slug);
            $this->assertSame((int) $parentCategory->id, (int) $category->parent_id);
            $this->assertDatabaseMissing('attribute_category', [
                'ads_category_id' => $category->id,
                'attribute_id' => $attr1->id,
            ]);
            $this->assertDatabaseHas('attribute_category', [
                'ads_category_id' => $category->id,
                'attribute_id' => $attr2->id,
            ]);

            // 2. Обновление со сменой slug, сбросом parent_id и очисткой attribute_ids
            $newSlug = 'cat-updated-final-' . uniqid();
            $finalName = 'Финальная категория ' . uniqid();
            $this->actingAs($user)->put(route('categories.update', $category), [
                'name' => $finalName,
                'slug' => $newSlug,
                'parent_id' => '',
                'attribute_ids' => [],
                'lang' => 'ru',
            ])->assertRedirect(route('categories.edit', $category) . '?lang=ru')
                ->assertSessionHasNoErrors();

            $category->refresh();
            $this->assertSame($finalName, $category->name);
            $this->assertSame($newSlug, $category->slug);
            $this->assertNull($category->parent_id);
            $this->assertSame(0, $category->attributes()->count());
        });
    }

    #[Test]
    public function admin_can_delete_category_and_detach_pivot_records(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            $attr = Attribute::create([
                'name' => 'Атрибут удаляемой категории ' . uniqid(),
                'slug' => 'del_cat_attr_' . uniqid(),
                'type' => 'text',
            ]);

            $category = Category::create([
                'name' => 'Категория на удаление ' . uniqid(),
                'slug' => 'cat-delete-' . uniqid(),
                'parent_id' => null,
            ]);
            $category->attributes()->sync([$attr->id]);

            $this->assertDatabaseHas('ads_categories', ['id' => $category->id]);
            $this->assertDatabaseHas('attribute_category', [
                'ads_category_id' => $category->id,
                'attribute_id' => $attr->id,
            ]);

            $this->actingAs($user)
                ->delete(route('categories.destroy', $category))
                ->assertRedirect(route('categories.index'));

            $this->assertDatabaseMissing('ads_categories', ['id' => $category->id]);
            $this->assertDatabaseMissing('attribute_category', [
                'ads_category_id' => $category->id,
                'attribute_id' => $attr->id,
            ]);
        });
    }

    #[Test]
    public function category_validation_rejects_invalid_payloads_on_store_and_update(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            $existingCategory = Category::create([
                'name' => 'Существующая категория ' . uniqid(),
                'slug' => 'existing-cat-slug-' . uniqid(),
                'parent_id' => null,
            ]);
            $attribute = Attribute::firstOrFail();

            // 1. Пустой запрос: name обязателен
            $this->actingAs($user)
                ->from(route('categories.create'))
                ->post(route('categories.store'), [])
                ->assertRedirect(route('categories.create'))
                ->assertSessionHasErrors(['name']);

            // 2. Превышение длины name (>255), невалидный slug (alpha_dash), несуществующий parent_id, невалидные attribute_ids
            $this->actingAs($user)
                ->from(route('categories.create'))
                ->post(route('categories.store'), [
                    'name' => str_repeat('a', 256),
                    'slug' => 'invalid slug!@#',
                    'parent_id' => 999999999,
                    'attribute_ids' => ['not-an-int', 999999999],
                ])
                ->assertRedirect(route('categories.create'))
                ->assertSessionHasErrors([
                    'name',
                    'slug',
                    'parent_id',
                    'attribute_ids.0',
                    'attribute_ids.1',
                ]);

            // 3. Превышение длины slug (>255) и дубликаты в attribute_ids.* (distinct)
            $this->actingAs($user)
                ->from(route('categories.create'))
                ->post(route('categories.store'), [
                    'name' => 'Категория с длинным slug и дублями',
                    'slug' => str_repeat('c', 256),
                    'attribute_ids' => [$attribute->id, $attribute->id],
                ])
                ->assertRedirect(route('categories.create'))
                ->assertSessionHasErrors(['slug', 'attribute_ids.0', 'attribute_ids.1']);

            // 4. Неуникальный slug при создании
            $this->actingAs($user)
                ->from(route('categories.create'))
                ->post(route('categories.store'), [
                    'name' => 'Дубликат slug',
                    'slug' => $existingCategory->slug,
                ])
                ->assertRedirect(route('categories.create'))
                ->assertSessionHasErrors(['slug']);

            // 5. При обновлении: нельзя выбрать саму себя родителем (Rule::notIn) и нельзя занять чужой slug
            $secondCategory = Category::create([
                'name' => 'Вторая категория ' . uniqid(),
                'slug' => 'second-cat-slug-' . uniqid(),
                'parent_id' => null,
            ]);

            $this->actingAs($user)
                ->from(route('categories.edit', $secondCategory))
                ->put(route('categories.update', $secondCategory), [
                    'name' => 'Самоссылка и чужой slug',
                    'slug' => $existingCategory->slug,
                    'parent_id' => $secondCategory->id,
                ])
                ->assertRedirect(route('categories.edit', $secondCategory))
                ->assertSessionHasErrors(['slug', 'parent_id']);
        });
    }
}
