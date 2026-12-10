<?php

namespace Modules\Adverts\Validations;

class NedvijimostValidation extends AdvertsValidation
{
    public function rules(array $data, $id = null): array
    {
        $rules = array_merge(parent::rules($data, $id), [
            'features' => ['nullable', 'array'],
            'features.*' => ['integer', 'exists:features,id'],
            'property_types' => ['nullable', 'array'],
        ]);

        if ((int) ($data['ads_category_id'] ?? 0) === 3) {
            $rules = array_merge($rules, [
                'property_types.*.id' => ['nullable', 'integer', 'exists:listing_property_types,id'],
                'property_types.*.room_type_id' => ['required', 'integer', 'exists:room_types,id'],
                'property_types.*.num' => ['required', 'integer', 'min:0', 'max:65535'],
                'property_types.*.persons' => ['required', 'integer', 'min:1', 'max:65535'],
                'property_types.*.price' => ['required', 'integer', 'min:0'],
                'property_types.*.rooms' => ['nullable', 'array'],
                'property_types.*.rooms.*.id' => ['nullable', 'integer', 'exists:listing_rooms,id'],
                'property_types.*.rooms.*.name' => ['required', 'string', 'max:255'],
                'property_types.*.rooms.*.description' => ['nullable', 'string'],
                'property_types.*.rooms.*.num' => ['required', 'integer', 'min:1', 'max:65535'],
                'property_types.*.rooms.*.persons' => ['required', 'integer', 'min:1', 'max:65535'],
                'property_types.*.rooms.*.price' => ['required', 'integer', 'min:0'],
            ]);
        }

        return $rules;
    }

    public function messages(): array
    {
        return array_merge(parent::messages(), [
            'features.array' => 'Удобства должны быть переданы массивом.',
            'features.*.exists' => 'Выбрано несуществующее удобство.',
            'property_types.array' => 'Типы размещения должны быть переданы массивом.',
            'property_types.*.room_type_id.required' => 'Выберите тип размещения.',
            'property_types.*.room_type_id.exists' => 'Выбранный тип размещения не найден в справочнике.',
            'property_types.*.num.required' => 'Укажите количество единиц для типа размещения.',
            'property_types.*.num.integer' => 'Количество единиц типа размещения должно быть целым числом.',
            'property_types.*.num.min' => 'Количество единиц типа размещения не может быть отрицательным.',
            'property_types.*.persons.required' => 'Укажите вместимость (человек) для типа размещения.',
            'property_types.*.persons.integer' => 'Вместимость типа размещения должна быть целым числом.',
            'property_types.*.persons.min' => 'Вместимость типа размещения должна быть не меньше 1.',
            'property_types.*.price.required' => 'Укажите цену для типа размещения.',
            'property_types.*.price.integer' => 'Цена типа размещения должна быть целым числом.',
            'property_types.*.price.min' => 'Цена типа размещения не может быть отрицательной.',
            'property_types.*.rooms.array' => 'Комнаты должны быть переданы массивом.',
            'property_types.*.rooms.*.name.required' => 'Укажите название комнаты.',
            'property_types.*.rooms.*.name.max' => 'Название комнаты не должно превышать 255 символов.',
            'property_types.*.rooms.*.num.required' => 'Укажите количество комнат.',
            'property_types.*.rooms.*.num.integer' => 'Количество комнат должно быть целым числом.',
            'property_types.*.rooms.*.num.min' => 'Количество комнат должно быть не меньше 1.',
            'property_types.*.rooms.*.persons.required' => 'Укажите количество мест в комнате.',
            'property_types.*.rooms.*.persons.integer' => 'Количество мест в комнате должно быть целым числом.',
            'property_types.*.rooms.*.persons.min' => 'Количество мест в комнате должно быть не меньше 1.',
            'property_types.*.rooms.*.price.required' => 'Укажите цену комнаты.',
            'property_types.*.rooms.*.price.integer' => 'Цена комнаты должна быть целым числом.',
            'property_types.*.rooms.*.price.min' => 'Цена комнаты не может быть отрицательной.',
        ]);
    }
}
