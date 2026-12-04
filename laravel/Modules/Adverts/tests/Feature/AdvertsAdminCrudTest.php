<?php

namespace Modules\Adverts\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Adverts\Model\Category\Model as Category;
use Modules\Adverts\Model\Listing\Model as Listing;
use Modules\Auth\Model\Users\Model as User;
use Modules\Chat\Tests\Support\ChatTestSnapshot;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class AdvertsAdminCrudTest extends TestCase
{
    #[Test]
    public function admin_adverts_index_create_store_edit_update_destroy_and_sidebar_work_without_leaving_db_traces(): void
    {
        $snapshot = ChatTestSnapshot::capture();
        $maxListingIdBefore = (int) DB::table('listings')->max('id');

        try {
            // 1. Гость перенаправляется на login (middleware auth.admin)
            $this->get(route('adverts.index'))->assertRedirect(route('login'));

            $user = User::where('blocked', 0)->first() ?? User::firstOrFail();
            $category = Category::firstOrFail();

            // 2. Список объявлений /admin/adverts рендерит данные из сидера и ссылку в sidebar
            $indexResponse = $this->actingAs($user)->get(route('adverts.index'));
            $indexResponse->assertOk();
            $indexResponse->assertSee('Объявления');
            $indexResponse->assertSee(route('adverts.index'), false);
            $indexResponse->assertSee(route('adverts.create'), false);

            $firstSeedListing = Listing::first();
            if ($firstSeedListing) {
                $indexResponse->assertSee($firstSeedListing->title);
            }

            // 3. Форма создания /admin/adverts/create
            $createResponse = $this->actingAs($user)->get(route('adverts.create'));
            $createResponse->assertOk();
            $createResponse->assertSee(route('adverts.store'), false);
            $createResponse->assertSee('<div id="app">', false);
            $createResponse->assertSee('id="dynamic-attributes-root"', false);
            $createResponse->assertSee('<admin-listing-create></admin-listing-create>', false);
            $createResponse->assertSee('Modules/Adverts/resources/assets/js/app.js', false);

            // 3.1. API получения атрибутов категории GET /api/categories/{category}/attributes
            Sanctum::actingAs($user);
            $attrsResponse = $this->getJson(route('api.categories.attributes', ['category' => $category->id]));
            $attrsResponse->assertOk()
                ->assertJsonPath('data.category_id', $category->id)
                ->assertJsonStructure([
                    'data' => [
                        'category_id',
                        'attributes' => [
                            '*' => ['id', 'name', 'slug', 'type', 'options'],
                        ],
                    ],
                ]);

            // 4. Валидация при пустом запросе POST /admin/adverts
            $invalidResponse = $this->actingAs($user)
                ->from(route('adverts.create'))
                ->post(route('adverts.store'), []);
            $invalidResponse->assertRedirect(route('adverts.create'));
            $invalidResponse->assertSessionHasErrors(['ads_category_id', 'title', 'description', 'price']);

            // 5. Создание объявления POST /admin/adverts
            $uniqueTitle = 'Тестовое объявление CRUD ' . uniqid();
            $storeResponse = $this->actingAs($user)->post(route('adverts.store'), [
                'ads_category_id' => $category->id,
                'title' => $uniqueTitle,
                'description' => 'Подробное тестовое описание товара',
                'price' => 125000,
                'status' => 'active',
                'properties' => [
                    'year' => '2025',
                ],
            ]);

            $storeResponse->assertRedirect(route('adverts.index'));

            $created = Listing::where('title', $uniqueTitle)->first();
            $this->assertNotNull($created, 'Объявление должно быть создано в таблице listings');
            $this->assertSame((int) $user->id, (int) $created->user_id);
            $this->assertSame(125000, (int) $created->price);
            $this->assertSame('2025', (string) ($created->properties['year'] ?? null));

            // 6. Страница редактирования GET /admin/adverts/{advert}/edit
            $editResponse = $this->actingAs($user)->get(route('adverts.edit', $created));
            $editResponse->assertOk();
            $editResponse->assertSee($uniqueTitle);

            // 7. Обновление PUT /admin/adverts/{advert}
            $updatedTitle = $uniqueTitle . ' Обновлено';
            $updateResponse = $this->actingAs($user)->put(route('adverts.update', $created), [
                'ads_category_id' => $category->id,
                'title' => $updatedTitle,
                'description' => 'Обновленное описание товара',
                'price' => 139000,
                'status' => 'sold',
                'lang' => 'ru',
            ]);

            $updateResponse->assertRedirect(route('adverts.edit', $created) . '?lang=ru');
            $created->refresh();
            $this->assertSame($updatedTitle, $created->title);
            $this->assertSame(139000, (int) $created->price);
            $this->assertSame('sold', $created->status);

            // 8. Удаление DELETE /admin/adverts/{advert}
            $deleteResponse = $this->actingAs($user)->delete(route('adverts.destroy', $created));
            $deleteResponse->assertRedirect(route('adverts.index'));
            $this->assertDatabaseMissing('listings', ['id' => $created->id]);
        } finally {
            DB::table('listings')->where('id', '>', $maxListingIdBefore)->delete();
            DB::statement('ALTER TABLE listings AUTO_INCREMENT = ' . ($maxListingIdBefore + 1));
            ChatTestSnapshot::restore($snapshot, 'adverts_test:snapshot', 'adverts-test-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }
}
