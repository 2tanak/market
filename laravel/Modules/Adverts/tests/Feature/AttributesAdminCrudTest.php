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
    private function getAdminUser(): User
    {
        return User::where('blocked', 0)->first() ?? User::firstOrFail();
    }

    private function withDatabaseRollback(callable $callback): void
    {
        $snapshot = ChatTestSnapshot::capture();
        $maxAttributeIdBefore = (int) DB::table('attributes')->max('id');

        try {
            $callback($this->getAdminUser());
        } finally {
            DB::table('attributes')->where('id', '>', $maxAttributeIdBefore)->delete();
            DB::statement('ALTER TABLE attributes AUTO_INCREMENT = ' . ($maxAttributeIdBefore + 1));
            ChatTestSnapshot::restore($snapshot, 'attributes_test:snapshot', 'attributes-test-unused-%');
        }

        ChatTestSnapshot::assertMatchesSnapshot($this, $snapshot);
    }

    #[Test]
    public function admin_attributes_pages_and_slug_select_render_correctly(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            // Гость перенаправляется на login (middleware auth.admin)
            $this->get(route('attributes.index'))->assertRedirect(route('login'));

            // Список атрибутов /admin/attributes и ссылка в sidebar
            $indexResponse = $this->actingAs($user)->get(route('attributes.index'));
            $indexResponse->assertOk();
            $indexResponse->assertSee('Атрибуты');
            $indexResponse->assertSee(route('attributes.index'), false);
            $indexResponse->assertSee(route('attributes.create'), false);

            // Форма создания /admin/attributes/create с выпадающим списком slug из Attribute::DEFAULT_SLUGS
            $createResponse = $this->actingAs($user)->get(route('attributes.create'));
            $createResponse->assertOk();
            $createResponse->assertSee(route('attributes.store'), false);
            $createResponse->assertDontSee('name="category_ids[]"', false);
            $createResponse->assertSee('<select name="slug" id="slug"', false);
            foreach (Attribute::DEFAULT_SLUGS as $slugKey => $slugLabel) {
                $createResponse->assertSee('value="' . $slugKey . '"', false);
                $createResponse->assertSee($slugLabel);
            }
        });
    }

    #[Test]
    public function admin_can_create_attribute_from_form_fields_and_persist_to_database(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            // 1. Создание select-атрибута с пустым slug (автогенерация из name) и массивом options[]
            $uniqueName = 'Объем памяти CRUD ' . uniqid();
            $storeResponse = $this->actingAs($user)->post(route('attributes.store'), [
                'name' => $uniqueName,
                'slug' => '',
                'type' => 'select',
                'options' => ['64 ГБ', '128 ГБ', '256 ГБ'],
            ]);

            $storeResponse->assertRedirect(route('attributes.index'));
            $storeResponse->assertSessionHasNoErrors();

            $created = Attribute::where('name', $uniqueName)->first();
            $this->assertNotNull($created, 'Атрибут должен быть создан в таблице attributes');
            $this->assertNotEmpty($created->slug);
            $this->assertSame('select', $created->type);
            $this->assertSame(['64 ГБ', '128 ГБ', '256 ГБ'], $created->options);

            // 2. Создание атрибута с явным латинским slug
            $explicitSlug = 'fake_attr_' . uniqid();
            $explicitName = 'Тестовый числовой атрибут ' . uniqid();
            $this->actingAs($user)->post(route('attributes.store'), [
                'name' => $explicitName,
                'slug' => $explicitSlug,
                'type' => 'integer',
            ])->assertRedirect(route('attributes.index'))
                ->assertSessionHasNoErrors();

            $this->assertDatabaseHas('attributes', [
                'name' => $explicitName,
                'slug' => $explicitSlug,
                'type' => 'integer',
            ]);

            // 3. Создание атрибута с кириллическим slug (проходит alpha_dash и транслитерируется в латиницу)
            $cyrillicName = 'Цвет кузова CRUD ' . uniqid();
            $this->actingAs($user)->post(route('attributes.store'), [
                'name' => $cyrillicName,
                'slug' => 'Цвет_кузова_тест',
                'type' => 'text',
            ])->assertRedirect(route('attributes.index'))
                ->assertSessionHasNoErrors();

            $this->assertDatabaseHas('attributes', [
                'name' => $cyrillicName,
                'slug' => 'cvet_kuzova_test',
                'type' => 'text',
            ]);

            // 4. Проверка мутатора модели напрямую
            $modelInstance = new Attribute(['slug' => 'Объём двигателя']);
            $this->assertSame('obieem_dvigatelia', $modelInstance->slug);

            $latinInstance = new Attribute(['slug' => 'engine-volume']);
            $this->assertSame('engine-volume', $latinInstance->slug);
        });
    }

    #[Test]
    public function admin_can_update_attribute_and_persist_changes_to_database(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            $initialSlug = 'update_slug_' . uniqid();
            $attribute = Attribute::create([
                'name' => 'Исходный атрибут ' . uniqid(),
                'slug' => $initialSlug,
                'type' => 'select',
                'options' => ['Вариант 1', 'Вариант 2'],
            ]);

            // Страница редактирования открывается
            $editResponse = $this->actingAs($user)->get(route('attributes.edit', $attribute));
            $editResponse->assertOk();
            $editResponse->assertSee($attribute->name);

            // Обновление с сохранением того же slug (проверка Rule::unique()->ignore($id))
            $sameSlugName = 'Обновлённый с тем же slug ' . uniqid();
            $this->actingAs($user)->put(route('attributes.update', $attribute), [
                'name' => $sameSlugName,
                'slug' => $initialSlug,
                'type' => 'checkbox',
                'options' => ['Опция A', 'Опция B'],
                'lang' => 'ru',
            ])->assertRedirect(route('attributes.edit', $attribute) . '?lang=ru')
                ->assertSessionHasNoErrors();

            $attribute->refresh();
            $this->assertSame($sameSlugName, $attribute->name);
            $this->assertSame($initialSlug, $attribute->slug);
            $this->assertSame('checkbox', $attribute->type);
            $this->assertSame(['Опция A', 'Опция B'], $attribute->options);

            // Обновление со сменой slug и сменой типа на integer (options очищаются в null)
            $newSlug = 'updated_slug_' . uniqid();
            $updatedName = 'Финальное имя ' . uniqid();
            $this->actingAs($user)->put(route('attributes.update', $attribute), [
                'name' => $updatedName,
                'slug' => $newSlug,
                'type' => 'integer',
                'options' => '',
                'lang' => 'ru',
            ])->assertRedirect(route('attributes.edit', $attribute) . '?lang=ru')
                ->assertSessionHasNoErrors();

            $attribute->refresh();
            $this->assertSame($updatedName, $attribute->name);
            $this->assertSame($newSlug, $attribute->slug);
            $this->assertSame('integer', $attribute->type);
            $this->assertNull($attribute->options);
        });
    }

    #[Test]
    public function admin_can_delete_attribute_and_remove_it_from_database(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            $attribute = Attribute::create([
                'name' => 'Атрибут на удаление ' . uniqid(),
                'slug' => 'delete_slug_' . uniqid(),
                'type' => 'text',
                'options' => null,
            ]);

            $this->assertDatabaseHas('attributes', ['id' => $attribute->id]);

            $deleteResponse = $this->actingAs($user)->delete(route('attributes.destroy', $attribute));
            $deleteResponse->assertRedirect(route('attributes.index'));

            $this->assertDatabaseMissing('attributes', ['id' => $attribute->id]);
        });
    }

    #[Test]
    public function attribute_validation_rejects_invalid_payloads_on_store_and_update(): void
    {
        $this->withDatabaseRollback(function (User $user): void {
            $existingAttr = Attribute::create([
                'name' => 'Существующий атрибут ' . uniqid(),
                'slug' => 'existing_unique_' . uniqid(),
                'type' => 'text',
            ]);

            // 1. Пустой запрос: обязательны name и type
            $this->actingAs($user)
                ->from(route('attributes.create'))
                ->post(route('attributes.store'), [])
                ->assertRedirect(route('attributes.create'))
                ->assertSessionHasErrors(['name', 'type']);

            // 2. Превышение длины name (>255), невалидный slug (пробелы/символы, >100), недопустимый type
            $this->actingAs($user)
                ->from(route('attributes.create'))
                ->post(route('attributes.store'), [
                    'name' => str_repeat('a', 256),
                    'slug' => 'invalid slug!@#',
                    'type' => 'invalid_type',
                ])
                ->assertRedirect(route('attributes.create'))
                ->assertSessionHasErrors(['name', 'slug', 'type']);

            $this->actingAs($user)
                ->from(route('attributes.create'))
                ->post(route('attributes.store'), [
                    'name' => 'Длинный slug',
                    'slug' => str_repeat('s', 101),
                    'type' => 'text',
                ])
                ->assertRedirect(route('attributes.create'))
                ->assertSessionHasErrors(['slug']);

            // 3. Неуникальный slug при создании
            $this->actingAs($user)
                ->from(route('attributes.create'))
                ->post(route('attributes.store'), [
                    'name' => 'Дубликат slug',
                    'slug' => $existingAttr->slug,
                    'type' => 'text',
                ])
                ->assertRedirect(route('attributes.create'))
                ->assertSessionHasErrors(['slug']);

            // 4. Неуникальный slug при обновлении (попытка занять чужой slug)
            $secondAttr = Attribute::create([
                'name' => 'Второй атрибут ' . uniqid(),
                'slug' => 'second_unique_' . uniqid(),
                'type' => 'text',
            ]);

            $this->actingAs($user)
                ->from(route('attributes.edit', $secondAttr))
                ->put(route('attributes.update', $secondAttr), [
                    'name' => 'Обновлённый второй',
                    'slug' => $existingAttr->slug,
                    'type' => 'text',
                ])
                ->assertRedirect(route('attributes.edit', $secondAttr))
                ->assertSessionHasErrors(['slug']);

            // 5. Обязательность options для select и checkbox
            foreach (['select', 'checkbox'] as $typeWithOptions) {
                $this->actingAs($user)
                    ->from(route('attributes.create'))
                    ->post(route('attributes.store'), [
                        'name' => 'Без опций ' . $typeWithOptions,
                        'slug' => 'no_opts_' . $typeWithOptions . '_' . uniqid(),
                        'type' => $typeWithOptions,
                    ])
                    ->assertRedirect(route('attributes.create'))
                    ->assertSessionHasErrors(['options']);
            }

            // 6. Проверка options.*: пустой элемент, дубликаты (distinct), длина >255
            $this->actingAs($user)
                ->from(route('attributes.create'))
                ->post(route('attributes.store'), [
                    'name' => 'Дубли опций',
                    'slug' => 'dup_opts_' . uniqid(),
                    'type' => 'select',
                    'options' => ['Красный', 'Красный'],
                ])
                ->assertRedirect(route('attributes.create'))
                ->assertSessionHasErrors(['options.0', 'options.1']);

            $this->actingAs($user)
                ->from(route('attributes.create'))
                ->post(route('attributes.store'), [
                    'name' => 'Пустая и длинная опции',
                    'slug' => 'bad_opts_' . uniqid(),
                    'type' => 'select',
                    'options' => ['', str_repeat('x', 256)],
                ])
                ->assertRedirect(route('attributes.create'))
                ->assertSessionHasErrors(['options.0', 'options.1']);

            // 7. Проверка categories.* (если передаются)
            $this->actingAs($user)
                ->from(route('attributes.create'))
                ->post(route('attributes.store'), [
                    'name' => 'Невалидные категории',
                    'slug' => 'bad_cats_' . uniqid(),
                    'type' => 'text',
                    'categories' => [
                        [
                            'ads_category_id' => 999999999,
                            'is_required' => 'not-a-bool',
                            'sort_order' => 70000,
                        ],
                    ],
                ])
                ->assertRedirect(route('attributes.create'))
                ->assertSessionHasErrors([
                    'categories.0.ads_category_id',
                    'categories.0.is_required',
                    'categories.0.sort_order',
                ]);
        });
    }
}
