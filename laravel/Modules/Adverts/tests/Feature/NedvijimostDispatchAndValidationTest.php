<?php

namespace Modules\Adverts\Tests\Feature;

use Illuminate\Support\Facades\DB;
use Modules\Adverts\Http\Controllers\Admin\AdvertsController;
use Modules\Adverts\Http\Controllers\Admin\Extends\Action\Nedvijimost\DeleteAction as NedvijimostDeleteAction;
use Modules\Adverts\Http\Controllers\Admin\Extends\Action\Nedvijimost\UpdateAction as NedvijimostUpdateAction;
use Modules\Adverts\Http\Controllers\Admin\Extends\Controllers\NedvijimostController;
use Modules\Adverts\Model\Feature\Model as Feature;
use Modules\Adverts\Model\FeatureCategory\Model as FeatureCategory;
use Modules\Adverts\Model\Listing\Model as Listing;
use Modules\Adverts\Model\ListingPropertyType\Model as ListingPropertyType;
use Modules\Adverts\Model\RoomType\Model as RoomType;
use Modules\Auth\Model\Users\Model as User;
use Modules\Chat\Tests\Support\ChatTestSnapshot;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use Tests\TestCase;

#[Group('test_adverts')]
#[Group('check_nedvijimost')]
class NedvijimostDispatchAndValidationTest extends TestCase
{
    private function getAdminUser(): User
    {
        return User::where('blocked', 0)->first() ?? User::firstOrFail();
    }

    private function withDatabaseRollback(callable $callback): void
    {
        $snapshot = ChatTestSnapshot::capture();
        $maxListingId = (int) DB::table('listings')->max('id');
        $maxFeatureListingId = (int) DB::table('feature_listing')->max('id');
        $maxFeatureId = (int) DB::table('features')->max('id');
        $maxFeatureCatId = (int) DB::table('feature_categories')->max('id');
        $maxPropertyTypeId = (int) DB::table('listing_property_types')->max('id');
        $maxRoomTypeId = (int) DB::table('room_types')->max('id');

        try {
            $callback($this->getAdminUser());
        } finally {
            DB::table('listing_property_types')->where('id', '>', $maxPropertyTypeId)->delete();
            DB::table('feature_listing')->where('id', '>', $maxFeatureListingId)->delete();
            DB::table('listings')->where('id', '>', $maxListingId)->delete();
            DB::table('features')->where('id', '>', $maxFeatureId)->delete();
            DB::table('feature_categories')->where('id', '>', $maxFeatureCatId)->delete();
            DB::table('room_types')->where('id', '>', $maxRoomTypeId)->delete();

            DB::statement('ALTER TABLE listing_property_types AUTO_INCREMENT = ' . ($maxPropertyTypeId + 1));
            DB::statement('ALTER TABLE feature_listing AUTO_INCREMENT = ' . ($maxFeatureListingId + 1));
            DB::statement('ALTER TABLE listings AUTO_INCREMENT = ' . ($maxListingId + 1));
            DB::statement('ALTER TABLE features AUTO_INCREMENT = ' . ($maxFeatureId + 1));
            DB::statement('ALTER TABLE feature_categories AUTO_INCREMENT = ' . ($maxFeatureCatId + 1));
            DB::statement('ALTER TABLE room_types AUTO_INCREMENT = ' . ($maxRoomTypeId + 1));

            ChatTestSnapshot::restore($snapshot, 'nedvijimost_test:snapshot', 'nedvijimost-test-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    private function createFakeFeature(): Feature
    {
        $suffix = uniqid();
        $cat = FeatureCategory::create([
            'name' => 'Тест категория ' . $suffix,
            'slug' => 'test-fcat-' . $suffix,
            'sort_order' => 99,
        ]);

        return Feature::create([
            'feature_category_id' => $cat->id,
            'name' => 'Тест удобство ' . $suffix,
            'slug' => 'test-feat-' . $suffix,
            'in_card' => true,
            'sort_order' => 1,
        ]);
    }

    private function getOrCreateRoomType(): RoomType
    {
        return RoomType::first() ?? RoomType::create([
            'name' => 'Тест тип ' . uniqid(),
            'slug' => 'test-rtype-' . uniqid(),
            'sort_order' => 99,
        ]);
    }

    #[Test]
    public function real_estate_category_dispatches_to_nedvijimost_controller_and_extends_actions(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            $feature = $this->createFakeFeature();
            $title = 'Тест диспетчера недвижимости ' . uniqid();

            // 1. Для категории 3 (Недвижимость) срабатывает NedvijimostController и его экшены Extends\Action
            $this->actingAs($user)
                ->post(route('adverts.store'), [
                    'title' => $title,
                    'ads_category_id' => 3,
                    'price' => 300000,
                    'status' => 'active',
                    'description' => 'Недвижимость',
                    'features' => [$feature->id],
                ])
                ->assertRedirect(route('adverts.index'))
                ->assertSessionHasNoErrors();

            $route = app('router')->getRoutes()->getByName('adverts.store');
            $controller = $route->getController();

            $this->assertInstanceOf(NedvijimostController::class, $controller);
            $this->assertSame(NedvijimostUpdateAction::class, (new ReflectionProperty($controller, 'action_create'))->getValue($controller));
            $this->assertSame(NedvijimostUpdateAction::class, (new ReflectionProperty($controller, 'action_update'))->getValue($controller));
            $this->assertSame(NedvijimostDeleteAction::class, (new ReflectionProperty($controller, 'action_delete'))->getValue($controller));

            $created = Listing::where('title', $title)->firstOrFail();
            $this->assertDatabaseHas('feature_listing', [
                'listing_id' => $created->id,
                'feature_id' => $feature->id,
            ]);

            // 2. Для другой категории (1) диспетчер возвращает базовый AdvertsController (экшены из Entity)
            $otherTitle = 'Тест базовой категории ' . uniqid();
            $this->actingAs($user)
                ->post(route('adverts.store'), [
                    'title' => $otherTitle,
                    'ads_category_id' => 1,
                    'price' => 50000,
                    'status' => 'active',
                    'description' => 'Обычное объявление',
                    'features' => [$feature->id],
                ])
                ->assertRedirect(route('adverts.index'))
                ->assertSessionHasNoErrors();

            $baseController = $route->getController();
            $this->assertSame(AdvertsController::class, get_class($baseController));

            $otherListing = Listing::where('title', $otherTitle)->firstOrFail();
            $this->assertDatabaseMissing('feature_listing', [
                'listing_id' => $otherListing->id,
            ]);
        });
    }

    #[Test]
    public function category_change_fails_validation_when_features_or_property_types_exist(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            $feature = $this->createFakeFeature();
            $roomType = $this->getOrCreateRoomType();

            $listing = Listing::create([
                'user_id' => $user->id,
                'ads_category_id' => 3,
                'title' => 'Недвижимость с привязками ' . uniqid(),
                'description' => 'Описание',
                'price' => 200000,
                'status' => 'active',
            ]);

            // Случай 1: есть привязка к features → валидация блокирует смену категории
            $listing->features()->sync([$feature->id]);

            $this->actingAs($user)
                ->from(route('adverts.edit', $listing))
                ->put(route('adverts.update', $listing), [
                    'title' => $listing->title,
                    'ads_category_id' => 1,
                    'price' => 200000,
                    'status' => 'active',
                    'description' => 'Попытка смены категории с features',
                ])
                ->assertRedirect(route('adverts.edit', $listing))
                ->assertSessionHasErrors(['ads_category_id']);

            $this->assertSame(3, (int) $listing->fresh()->ads_category_id);

            // Случай 2: убрали features, но есть привязка к propertyTypes → валидация блокирует смену категории
            $listing->features()->detach();
            ListingPropertyType::create([
                'listing_id' => $listing->id,
                'room_type_id' => $roomType->id,
                'num' => 1,
                'persons' => 2,
                'price' => 15000,
                'sort_order' => 0,
            ]);

            $this->actingAs($user)
                ->from(route('adverts.edit', $listing))
                ->put(route('adverts.update', $listing), [
                    'title' => $listing->title,
                    'ads_category_id' => 1,
                    'price' => 200000,
                    'status' => 'active',
                    'description' => 'Попытка смены категории с propertyTypes',
                ])
                ->assertRedirect(route('adverts.edit', $listing))
                ->assertSessionHasErrors(['ads_category_id']);

            $this->assertSame(3, (int) $listing->fresh()->ads_category_id);
        });
    }

    #[Test]
    public function category_change_passes_validation_after_features_and_property_types_removed(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            $feature = $this->createFakeFeature();
            $roomType = $this->getOrCreateRoomType();

            $listing = Listing::create([
                'user_id' => $user->id,
                'ads_category_id' => 3,
                'title' => 'Недвижимость для перевода ' . uniqid(),
                'description' => 'Описание',
                'price' => 200000,
                'status' => 'active',
            ]);

            $listing->features()->sync([$feature->id]);
            ListingPropertyType::create([
                'listing_id' => $listing->id,
                'room_type_id' => $roomType->id,
                'num' => 1,
                'persons' => 2,
                'price' => 15000,
                'sort_order' => 0,
            ]);

            // Удаляем все привязки features и propertyTypes
            $listing->features()->detach();
            $listing->propertyTypes()->delete();

            // После удаления привязок смена категории 3 -> 1 проходит валидацию
            $this->actingAs($user)
                ->put(route('adverts.update', $listing), [
                    'title' => $listing->title,
                    'ads_category_id' => 1,
                    'price' => 200000,
                    'status' => 'active',
                    'description' => 'Успешный перевод в категорию 1',
                ])
                ->assertRedirect()
                ->assertSessionHasNoErrors();

            $this->assertSame(1, (int) $listing->fresh()->ads_category_id);
        });
    }
}
