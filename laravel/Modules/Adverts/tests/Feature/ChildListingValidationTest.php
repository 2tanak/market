<?php

namespace Modules\Adverts\Tests\Feature;

use Illuminate\Support\Facades\Validator;
use Modules\Adverts\Model\RoomType\Model as RoomType;
use Modules\Adverts\Validations\NedvijimostValidation;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('check_child_listing_validation')]
class ChildListingValidationTest extends TestCase
{
    private function basePayload(array $override = []): array
    {
        return array_merge([
            'title' => 'База отдыха у озера',
            'ads_category_id' => 3,
            'price' => 50000,
            'status' => 'active',
            'description' => 'Основное описание объекта',
        ], $override);
    }

    private function makeValidator(array $data): \Illuminate\Validation\Validator
    {
        $validation = new NedvijimostValidation;

        return Validator::make($data, $validation->rules($data), $validation->messages());
    }

    #[Test]
    public function validation_passes_when_child_listings_are_not_sent_or_empty(): void
    {
        // 1. Ключ property_types вообще не передан
        $v1 = $this->makeValidator($this->basePayload());
        $this->assertTrue($v1->passes(), 'Без property_types валидация должна проходить: ' . json_encode($v1->errors()->toArray(), JSON_UNESCAPED_UNICODE));

        // 2. Ключ property_types передан как null
        $v2 = $this->makeValidator($this->basePayload(['property_types' => null]));
        $this->assertTrue($v2->passes(), 'При property_types = null валидация должна проходить');

        // 3. Ключ property_types передан как пустой массив []
        $v3 = $this->makeValidator($this->basePayload(['property_types' => []]));
        $this->assertTrue($v3->passes(), 'При property_types = [] валидация должна проходить');
    }

    #[Test]
    public function validation_passes_when_valid_child_listing_and_rooms_are_sent(): void
    {
        $roomTypeId = RoomType::value('id');
        $this->assertNotNull($roomTypeId, 'В таблице room_types должна быть хотя бы одна запись');

        // С комнатами
        $vWithRooms = $this->makeValidator($this->basePayload([
            'property_types' => [
                [
                    'room_type_id' => $roomTypeId,
                    'title' => 'Коттедж Люкс',
                    'description' => 'Двухэтажный коттедж с видом на озеро',
                    'price' => 35000,
                    'rooms' => [
                        [
                            'name' => 'Спальня 1',
                            'description' => 'Двуспальная кровать',
                            'num' => 1,
                            'persons' => 2,
                            'price' => 15000,
                        ],
                    ],
                ],
            ],
        ]));
        $this->assertTrue($vWithRooms->passes(), 'Валидное дочернее объявление с комнатами должно проходить: ' . json_encode($vWithRooms->errors()->toArray(), JSON_UNESCAPED_UNICODE));

        // Без комнат (не пропускаем — минимум 1 комната обязательна)
        $vWithoutRooms = $this->makeValidator($this->basePayload([
            'property_types' => [
                [
                    'room_type_id' => $roomTypeId,
                    'title' => 'Домик Эконом',
                    'description' => 'Уютный домик на территории базы',
                    'price' => 15000,
                ],
            ],
        ]));
        $this->assertTrue($vWithoutRooms->fails(), 'Дочернее объявление без комнат не должно проходить валидацию');
        $this->assertTrue($vWithoutRooms->errors()->has('property_types.0.rooms'));
    }

    #[Test]
    public function validation_fails_when_child_listing_has_missing_or_invalid_fields(): void
    {
        // Пустые обязательные поля дочернего объявления
        $vEmpty = $this->makeValidator($this->basePayload([
            'property_types' => [
                [
                    'room_type_id' => '',
                    'title' => '',
                    'description' => '',
                    'price' => '',
                ],
            ],
        ]));

        $this->assertTrue($vEmpty->fails());
        $this->assertTrue($vEmpty->errors()->has('property_types.0.room_type_id'));
        $this->assertTrue($vEmpty->errors()->has('property_types.0.title'));
        $this->assertTrue($vEmpty->errors()->has('property_types.0.description'));
        $this->assertTrue($vEmpty->errors()->has('property_types.0.price'));

        // Несуществующие id и отрицательная цена
        $vInvalid = $this->makeValidator($this->basePayload([
            'property_types' => [
                [
                    'id' => 999999999,
                    'room_type_id' => 999999999,
                    'title' => 'Тест',
                    'description' => 'Описание',
                    'price' => -100,
                ],
            ],
        ]));

        $this->assertTrue($vInvalid->fails());
        $this->assertTrue($vInvalid->errors()->has('property_types.0.id'));
        $this->assertTrue($vInvalid->errors()->has('property_types.0.room_type_id'));
        $this->assertTrue($vInvalid->errors()->has('property_types.0.price'));
    }

    #[Test]
    public function validation_fails_when_child_listing_rooms_have_invalid_fields(): void
    {
        $roomTypeId = RoomType::value('id');
        $this->assertNotNull($roomTypeId);

        $v = $this->makeValidator($this->basePayload([
            'property_types' => [
                [
                    'room_type_id' => $roomTypeId,
                    'title' => 'Дом 1',
                    'description' => 'Описание дома',
                    'price' => 20000,
                    'rooms' => [
                        [
                            'id' => 999999999,
                            'name' => '',
                            'num' => 0,
                            'persons' => 0,
                            'price' => -50,
                        ],
                    ],
                ],
            ],
        ]));

        $this->assertTrue($v->fails());
        $this->assertTrue($v->errors()->has('property_types.0.rooms.0.id'));
        $this->assertTrue($v->errors()->has('property_types.0.rooms.0.name'));
        $this->assertTrue($v->errors()->has('property_types.0.rooms.0.num'));
        $this->assertTrue($v->errors()->has('property_types.0.rooms.0.persons'));
        $this->assertTrue($v->errors()->has('property_types.0.rooms.0.price'));
    }
}
