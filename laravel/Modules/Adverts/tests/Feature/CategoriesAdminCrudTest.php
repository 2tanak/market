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
    #[Test]
    public function admin_categories_crud_and_sidebar_work_without_leaving_db_traces(): void
    {
        $snapshot = ChatTestSnapshot::capture();
        $maxCategoryIdBefore = (int) DB::table('ads_categories')->max('id');
        $maxPivotIdBefore = (int) DB::table('attribute_category')->max('id');

        try {
            // 1. Гость перенаправляется на login (middleware auth.admin)
            $this->get(route('categories.index'))->assertRedirect(route('login'));

            $user = User::where('blocked', 0)->first() ?? User::firstOrFail();
            $parentCategory = Category::firstOrFail();
            $attribute = Attribute::firstOrFail();

            // 2. Список категорий /admin/categories и ссылка в sidebar
            $indexResponse = $this->actingAs($user)->get(route('categories.index'));
            $indexResponse->assertOk();
            $indexResponse->assertSee('Категории');
            $indexResponse->assertSee(route('categories.index'), false);
            $indexResponse->assertSee(route('categories.create'), false);
            $indexResponse->assertSee($parentCategory->name);

            // 3. Форма создания /admin/categories/create с мультиселектом атрибутов из get_attr()
            $createResponse = $this->actingAs($user)->get(route('categories.create'));
            $createResponse->assertOk();
            $createResponse->assertSee(route('categories.store'), false);
            $createResponse->assertSee('name="attributes[]"', false);
            $createResponse->assertSee('multiple', false);
            $createResponse->assertSee($attribute->name);

            // 4. Валидация при пустом запросе POST /admin/categories
            $invalidResponse = $this->actingAs($user)
                ->from(route('categories.create'))
                ->post(route('categories.store'), []);
            $invalidResponse->assertRedirect(route('categories.create'));
            $invalidResponse->assertSessionHasErrors(['name']);

            // 5. Создание категории POST /admin/categories с автогенерацией slug и привязкой атрибутов
            $uniqueName = 'Смартфоны CRUD ' . uniqid();
            $storeResponse = $this->actingAs($user)->post(route('categories.store'), [
                'name' => $uniqueName,
                'slug' => '',
                'parent_id' => $parentCategory->id,
                'attributes' => [$attribute->id],
            ]);

            $storeResponse->assertRedirect(route('categories.index'));

            $created = Category::where('name', $uniqueName)->first();
            $this->assertNotNull($created, 'Категория должна быть создана в таблице ads_categories');
            $this->assertNotEmpty($created->slug);
            $this->assertSame((int) $parentCategory->id, (int) $created->parent_id);
            $this->assertTrue($created->attributes()->where('attributes.id', $attribute->id)->exists());

            // 6. Страница редактирования GET /admin/categories/{category}/edit
            $editResponse = $this->actingAs($user)->get(route('categories.edit', $created));
            $editResponse->assertOk();
            $editResponse->assertSee($uniqueName);
            $editResponse->assertSee('selected', false);

            // 7. Обновление PUT /admin/categories/{category}
            $updatedName = $uniqueName . ' Обновлено';
            $updatedSlug = 'smartfony-updated-' . uniqid();
            $updateResponse = $this->actingAs($user)->put(route('categories.update', $created), [
                'name' => $updatedName,
                'slug' => $updatedSlug,
                'parent_id' => '',
                'attributes' => [],
                'lang' => 'ru',
            ]);

            $updateResponse->assertRedirect(route('categories.edit', $created) . '?lang=ru');
            $created->refresh();
            $this->assertSame($updatedName, $created->name);
            $this->assertSame($updatedSlug, $created->slug);
            $this->assertNull($created->parent_id);
            $this->assertSame(0, $created->attributes()->count());

            // 8. Удаление DELETE /admin/categories/{category}
            $deleteResponse = $this->actingAs($user)->delete(route('categories.destroy', $created));
            $deleteResponse->assertRedirect(route('categories.index'));
            $this->assertDatabaseMissing('ads_categories', ['id' => $created->id]);
        } finally {
            DB::table('attribute_category')->where('id', '>', $maxPivotIdBefore)->delete();
            DB::table('ads_categories')->where('id', '>', $maxCategoryIdBefore)->delete();
            DB::statement('ALTER TABLE attribute_category AUTO_INCREMENT = ' . ($maxPivotIdBefore + 1));
            DB::statement('ALTER TABLE ads_categories AUTO_INCREMENT = ' . ($maxCategoryIdBefore + 1));
            ChatTestSnapshot::restore($snapshot, 'categories_test:snapshot', 'categories-test-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }
}
