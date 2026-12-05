<?php

namespace Modules\Adverts\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Modules\Adverts\Model\Attribute\Model as Attribute;
use Modules\Auth\Model\Users\Model as User;
use Modules\Chat\Tests\Support\ChatTestSnapshot;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AttributesAdminCrudTest extends TestCase
{
    #[Test]
    public function admin_attributes_crud_and_sidebar_work_without_leaving_db_traces(): void
    {
        $snapshot = ChatTestSnapshot::capture();
        $maxAttributeIdBefore = (int) DB::table('attributes')->max('id');

        try {
            // 1. Гость перенаправляется на login (middleware auth.admin)
            $this->get(route('attributes.index'))->assertRedirect(route('login'));

            $user = User::where('blocked', 0)->first() ?? User::firstOrFail();

            // 2. Список атрибутов /admin/attributes и ссылка в sidebar
            $indexResponse = $this->actingAs($user)->get(route('attributes.index'));
            $indexResponse->assertOk();
            $indexResponse->assertSee('Атрибуты');
            $indexResponse->assertSee(route('attributes.index'), false);
            $indexResponse->assertSee(route('attributes.create'), false);

            $firstSeedAttr = Attribute::first();
            if ($firstSeedAttr) {
                $indexResponse->assertSee($firstSeedAttr->name);
            }

            // 3. Форма создания /admin/attributes/create (без вывода категорий)
            $createResponse = $this->actingAs($user)->get(route('attributes.create'));
            $createResponse->assertOk();
            $createResponse->assertSee(route('attributes.store'), false);
            $createResponse->assertDontSee('name="category_ids[]"', false);

            // 4. Валидация при пустом запросе POST /admin/attributes
            $invalidResponse = $this->actingAs($user)
                ->from(route('attributes.create'))
                ->post(route('attributes.store'), []);
            $invalidResponse->assertRedirect(route('attributes.create'));
            $invalidResponse->assertSessionHasErrors(['name', 'type']);

            // 5. Создание атрибута POST /admin/attributes (select + options)
            $uniqueName = 'Объем памяти CRUD ' . uniqid();
            $storeResponse = $this->actingAs($user)->post(route('attributes.store'), [
                'name' => $uniqueName,
                'slug' => '',
                'type' => 'select',
                'options' => "64 ГБ\n128 ГБ\n256 ГБ",
            ]);

            $storeResponse->assertRedirect(route('attributes.index'));

            $created = Attribute::where('name', $uniqueName)->first();
            $this->assertNotNull($created, 'Атрибут должен быть создан в таблице attributes');
            $this->assertNotEmpty($created->slug);
            $this->assertSame('select', $created->type);
            $this->assertSame(['64 ГБ', '128 ГБ', '256 ГБ'], $created->options);

            // 6. Страница редактирования GET /admin/attributes/{attribute}/edit
            $editResponse = $this->actingAs($user)->get(route('attributes.edit', $created));
            $editResponse->assertOk();
            $editResponse->assertSee($uniqueName);

            // 7. Обновление PUT /admin/attributes/{attribute}
            $updatedName = $uniqueName . ' Обновлено';
            $updatedSlug = 'storage_updated_' . uniqid();
            $updateResponse = $this->actingAs($user)->put(route('attributes.update', $created), [
                'name' => $updatedName,
                'slug' => $updatedSlug,
                'type' => 'integer',
                'options' => '',
                'lang' => 'ru',
            ]);

            $updateResponse->assertRedirect(route('attributes.edit', $created) . '?lang=ru');
            $created->refresh();
            $this->assertSame($updatedName, $created->name);
            $this->assertSame($updatedSlug, $created->slug);
            $this->assertSame('integer', $created->type);
            $this->assertNull($created->options);

            // 8. Удаление DELETE /admin/attributes/{attribute}
            $deleteResponse = $this->actingAs($user)->delete(route('attributes.destroy', $created));
            $deleteResponse->assertRedirect(route('attributes.index'));
            $this->assertDatabaseMissing('attributes', ['id' => $created->id]);

            // 9. Транслитерация кириллического slug при сохранении через форму и через модель
            $cyrillicAttrName = 'Цвет кузова CRUD ' . uniqid();
            $cyrillicStoreResponse = $this->actingAs($user)->post(route('attributes.store'), [
                'name' => $cyrillicAttrName,
                'slug' => 'Цвет кузова тест',
                'type' => 'text',
                'options' => '',
            ]);
            $cyrillicStoreResponse->assertRedirect(route('attributes.index'));

            $cyrillicCreated = Attribute::where('name', $cyrillicAttrName)->first();
            $this->assertNotNull($cyrillicCreated);
            $this->assertSame('cvet_kuzova_test', $cyrillicCreated->slug);

            $modelInstance = new Attribute(['slug' => 'Объём двигателя']);
            $this->assertSame('obieem_dvigatelia', $modelInstance->slug);

            $latinInstance = new Attribute(['slug' => 'engine-volume']);
            $this->assertSame('engine-volume', $latinInstance->slug);
        } finally {
            DB::table('attributes')->where('id', '>', $maxAttributeIdBefore)->delete();
            DB::statement('ALTER TABLE attributes AUTO_INCREMENT = ' . ($maxAttributeIdBefore + 1));
            ChatTestSnapshot::restore($snapshot, 'attributes_test:snapshot', 'attributes-test-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }
}
