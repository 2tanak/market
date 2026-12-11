<?php

namespace Modules\Adverts\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Modules\Adverts\Model\Feature\Model as Feature;
use Modules\Adverts\Model\FeatureCategory\Model as FeatureCategory;
use Modules\Adverts\Model\Listing\Model as Listing;
use Modules\Auth\Model\Users\Model as User;
use Modules\Chat\Tests\Support\ChatTestSnapshot;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('check_features_advert')]
class AdvertFeaturesCrudTest extends TestCase
{
    private function getAdminUser(): User
    {
        return User::where('blocked', 0)->first() ?? User::firstOrFail();
    }

    private function withDatabaseRollback(callable $callback): void
    {
        $snapshot = ChatTestSnapshot::capture();
        $maxFeatureListingIdBefore = (int) DB::table('feature_listing')->max('id');
        $maxListingIdBefore = (int) DB::table('listings')->max('id');
        $maxFeatureIdBefore = (int) DB::table('features')->max('id');
        $maxFeatureCategoryIdBefore = (int) DB::table('feature_categories')->max('id');

        try {
            $callback($this->getAdminUser());
        } finally {
            DB::table('feature_listing')->where('id', '>', $maxFeatureListingIdBefore)->delete();
            DB::table('listings')->where('id', '>', $maxListingIdBefore)->delete();
            DB::table('features')->where('id', '>', $maxFeatureIdBefore)->delete();
            DB::table('feature_categories')->where('id', '>', $maxFeatureCategoryIdBefore)->delete();

            DB::statement('ALTER TABLE feature_listing AUTO_INCREMENT = ' . ($maxFeatureListingIdBefore + 1));
            DB::statement('ALTER TABLE listings AUTO_INCREMENT = ' . ($maxListingIdBefore + 1));
            DB::statement('ALTER TABLE features AUTO_INCREMENT = ' . ($maxFeatureIdBefore + 1));
            DB::statement('ALTER TABLE feature_categories AUTO_INCREMENT = ' . ($maxFeatureCategoryIdBefore + 1));

            ChatTestSnapshot::restore($snapshot, 'adverts_features_test:snapshot', 'adverts-features-test-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    /**
     * @return array{FeatureCategory, Feature, Feature, Feature}
     */
    private function createFakeFeatures(): array
    {
        $suffix = uniqid();

        $featureCategory = FeatureCategory::create([
            'name' => 'Тест категория удобств ' . $suffix,
            'slug' => 'test-feature-cat-' . $suffix,
            'sort_order' => 99,
        ]);

        $feature1 = Feature::create([
            'feature_category_id' => $featureCategory->id,
            'name' => 'Фейк удобство 1 ' . $suffix,
            'slug' => 'fake-feature-1-' . $suffix,
            'in_card' => true,
            'sort_order' => 1,
        ]);

        $feature2 = Feature::create([
            'feature_category_id' => $featureCategory->id,
            'name' => 'Фейк удобство 2 ' . $suffix,
            'slug' => 'fake-feature-2-' . $suffix,
            'in_card' => false,
            'sort_order' => 2,
        ]);

        $feature3 = Feature::create([
            'feature_category_id' => $featureCategory->id,
            'name' => 'Фейк удобство 3 ' . $suffix,
            'slug' => 'fake-feature-3-' . $suffix,
            'in_card' => false,
            'sort_order' => 3,
        ]);

        return [$featureCategory, $feature1, $feature2, $feature3];
    }

    #[Test]
    public function admin_can_create_real_estate_listing_with_features_from_form(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            [$featureCategory, $feature1, $feature2, $feature3] = $this->createFakeFeatures();

            // На форме создания рендерится блок удобств с Vue-компонентом admin-features
            $createResponse = $this->actingAs($user)->get(route('adverts.create'));
            $createResponse->assertOk();
            $createResponse->assertSee('id="real-estate-features-block"', false);
            $createResponse->assertSee('<admin-features', false);
            $createResponse->assertSee(':categories=', false);

            // Создаём объявление «Недвижимость» (ads_category_id = 3) с выбранными удобствами
            $title = 'Фейк недвижимость с удобствами ' . uniqid();
            $this->actingAs($user)
                ->post(route('adverts.store'), [
                    'title' => $title,
                    'ads_category_id' => 3,
                    'price' => 250000,
                    'status' => 'active',
                    'description' => 'Тестовое объявление с удобствами',
                    'properties' => [
                        'rooms' => '2',
                        'city' => 'Алматы',
                    ],
                    'features' => [$feature1->id, $feature2->id],
                ])
                ->assertRedirect(route('adverts.index'))
                ->assertSessionHasNoErrors();

            $created = Listing::where('title', $title)->first();
            $this->assertNotNull($created);

            $this->assertDatabaseHas('feature_listing', [
                'listing_id' => $created->id,
                'feature_id' => $feature1->id,
            ]);
            $this->assertDatabaseHas('feature_listing', [
                'listing_id' => $created->id,
                'feature_id' => $feature2->id,
            ]);
            $this->assertDatabaseMissing('feature_listing', [
                'listing_id' => $created->id,
                'feature_id' => $feature3->id,
            ]);

            // На странице редактирования объявления недвижимости блок виден и выбранные ID переданы в :selected
            $editResponse = $this->actingAs($user)->get(route('adverts.edit', $created));
            $editResponse->assertOk();
            $editResponse->assertSee('id="real-estate-features-block"', false);
            $editResponse->assertSee('<admin-features', false);
            $editResponse->assertSee(':selected="[' . $feature1->id . ',' . $feature2->id . ']"', false);

            // Для другой категории (ads_category_id = 1) удобства не привязываются
            $otherTitle = 'Фейк электроника без удобств ' . uniqid();
            $this->actingAs($user)
                ->post(route('adverts.store'), [
                    'title' => $otherTitle,
                    'ads_category_id' => 1,
                    'price' => 99000,
                    'status' => 'active',
                    'description' => 'Не недвижимость',
                    'features' => [$feature1->id],
                ])
                ->assertRedirect(route('adverts.index'))
                ->assertSessionHasNoErrors();

            $otherListing = Listing::where('title', $otherTitle)->first();
            $this->assertNotNull($otherListing);
            $this->assertDatabaseMissing('feature_listing', [
                'listing_id' => $otherListing->id,
            ]);
        });
    }

    #[Test]
    public function admin_can_update_and_clear_listing_features_from_form(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            [, $feature1, $feature2, $feature3] = $this->createFakeFeatures();

            $listing = Listing::create([
                'user_id' => $user->id,
                'ads_category_id' => 3,
                'title' => 'Фейк обновление удобств ' . uniqid(),
                'description' => 'Начальное описание',
                'price' => 180000,
                'status' => 'active',
            ]);
            $listing->features()->sync([$feature1->id, $feature2->id]);

            // 1. Обновляем набор удобств: убираем feature1, добавляем feature3
            $this->actingAs($user)
                ->put(route('adverts.update', $listing), [
                    'title' => $listing->title,
                    'ads_category_id' => 3,
                    'price' => 190000,
                    'status' => 'active',
                    'description' => 'Обновлённое описание',
                    'features' => [$feature2->id, $feature3->id],
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();

            $this->assertDatabaseMissing('feature_listing', [
                'listing_id' => $listing->id,
                'feature_id' => $feature1->id,
            ]);
            $this->assertDatabaseHas('feature_listing', [
                'listing_id' => $listing->id,
                'feature_id' => $feature2->id,
            ]);
            $this->assertDatabaseHas('feature_listing', [
                'listing_id' => $listing->id,
                'feature_id' => $feature3->id,
            ]);

            // 2. Снимаем все галочки (features не передаётся) — привязки должны очиститься
            $this->actingAs($user)
                ->put(route('adverts.update', $listing), [
                    'title' => $listing->title,
                    'ads_category_id' => 3,
                    'price' => 190000,
                    'status' => 'active',
                    'description' => 'Без удобств',
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();

            $this->assertSame(0, DB::table('feature_listing')->where('listing_id', $listing->id)->count());

            // 3. При наличии привязанных удобств перевод из категории 3 в категорию 1 блокируется валидацией
            $listing->features()->sync([$feature1->id]);
            $this->assertSame(1, DB::table('feature_listing')->where('listing_id', $listing->id)->count());

            $this->actingAs($user)
                ->from(route('adverts.edit', $listing))
                ->put(route('adverts.update', $listing), [
                    'title' => $listing->title,
                    'ads_category_id' => 1,
                    'price' => 190000,
                    'status' => 'active',
                    'description' => 'Перевод в другую категорию',
                ])
                ->assertRedirect(route('adverts.edit', $listing))
                ->assertSessionHasErrors(['ads_category_id']);

            $listing->refresh();
            $this->assertSame(3, (int) $listing->ads_category_id);
            $this->assertSame(1, DB::table('feature_listing')->where('listing_id', $listing->id)->count());

            // 4. После снятия удобств перевод из категории 3 в категорию 1 проходит успешно
            $listing->features()->detach();

            $this->actingAs($user)
                ->put(route('adverts.update', $listing), [
                    'title' => $listing->title,
                    'ads_category_id' => 1,
                    'price' => 190000,
                    'status' => 'active',
                    'description' => 'Перевод в другую категорию без удобств',
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();

            $listing->refresh();
            $this->assertSame(1, (int) $listing->ads_category_id);
        });
    }

    #[Test]
    public function admin_can_delete_listing_and_detach_features(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            [, $feature1, $feature2] = $this->createFakeFeatures();

            $listing = Listing::create([
                'user_id' => $user->id,
                'ads_category_id' => 3,
                'title' => 'Фейк удаление с удобствами ' . uniqid(),
                'description' => 'Будет удалено вместе с удобствами',
                'price' => 210000,
                'status' => 'active',
            ]);
            $listing->features()->sync([$feature1->id, $feature2->id]);

            $this->assertDatabaseHas('listings', ['id' => $listing->id]);
            $this->assertSame(2, DB::table('feature_listing')->where('listing_id', $listing->id)->count());

            $this->actingAs($user)
                ->delete(route('adverts.destroy', $listing))
                ->assertRedirect(route('adverts.index'));

            $this->assertDatabaseMissing('listings', ['id' => $listing->id]);
            $this->assertSame(0, DB::table('feature_listing')->where('listing_id', $listing->id)->count());
        });
    }

    #[Test]
    public function listing_features_validation_rejects_invalid_feature_ids(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            $title = 'Фейк невалидные удобства ' . uniqid();

            $this->actingAs($user)
                ->post(route('adverts.store'), [
                    'title' => $title,
                    'ads_category_id' => 3,
                    'price' => 100000,
                    'status' => 'active',
                    'description' => 'Тест валидации',
                    'features' => 'not-an-array',
                ])
                ->assertSessionHasErrors(['features']);

            $this->actingAs($user)
                ->post(route('adverts.store'), [
                    'title' => $title,
                    'ads_category_id' => 3,
                    'price' => 100000,
                    'status' => 'active',
                    'description' => 'Тест валидации',
                    'features' => [999999999],
                ])
                ->assertSessionHasErrors(['features.0']);

            $this->assertDatabaseMissing('listings', ['title' => $title]);
        });
    }
}
