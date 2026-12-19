<?php

namespace Modules\Adverts\Validations;

use Illuminate\Support\Facades\Storage;

class NedvijimostValidation extends AdvertsValidation
{
    public function rules(array $data, $id = null): array
    {
        $rules = array_merge(parent::rules($data, $id), [
            'room_type_id' => ['nullable', 'integer', 'exists:room_types,id'],
            'features' => ['nullable', 'array'],
            'features.*' => ['integer', 'exists:features,id'],
            'property_types' => ['nullable', 'array'],
        ]);

        if ((int) ($data['ads_category_id'] ?? 0) === 3 && ! empty($data['property_types']) && is_array($data['property_types'])) {
            $rules = array_merge($rules, [
                'property_types.*.id' => ['nullable', 'integer', 'exists:listings,id'],
                'property_types.*.room_type_id' => ['required', 'integer', 'exists:room_types,id'],
                'property_types.*.title' => ['required', 'string', 'max:255'],
                'property_types.*.description' => ['required', 'string'],
                'property_types.*.price' => ['required', 'integer', 'min:0'],
                'property_types.*.existing_slider_images' => ['nullable', 'array'],
                'property_types.*.existing_slider_images.*' => ['required', 'integer', 'exists:files,id'],
                'property_types.*.slider_images' => ['nullable', 'array'],
                'property_types.*.slider_images.*' => [
                    'required',
                    'string',
                    'regex:/^temp\/sliders\/.+$/',
                    function ($attribute, $value, $fail) {
                        if (Storage::disk('local')->exists($value)) {
                            $fileSizeInMb = Storage::disk('local')->size($value) / 1024 / 1024;
                            if ($fileSizeInMb > 5) {
                                $fail('Размер изображения слайдера не должен превышать 5 МБ.');
                            }
                        }
                    },
                ],
                'property_types.*.rooms' => ['required', 'array', 'min:1'],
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
            'room_type_id.exists' => 'Выбранный тип недвижимости не найден в справочнике.',
            'features.array' => 'Удобства должны быть переданы массивом.',
            'features.*.exists' => 'Выбрано несуществующее удобство.',
            'property_types.array' => 'Дочерние объявления должны быть переданы массивом.',
            'property_types.*.id.exists' => 'Указанное дочернее объявление не найдено.',
            'property_types.*.room_type_id.required' => 'Выберите тип жилья.',
            'property_types.*.room_type_id.exists' => 'Выбранный тип жилья не найден в справочнике.',
            'property_types.*.title.required' => 'Укажите заголовок дочернего объявления.',
            'property_types.*.title.max' => 'Заголовок дочернего объявления не должен превышать 255 символов.',
            'property_types.*.description.required' => 'Укажите описание дочернего объявления.',
            'property_types.*.price.required' => 'Укажите цену дочернего объявления.',
            'property_types.*.price.integer' => 'Цена дочернего объявления должна быть целым числом.',
            'property_types.*.price.min' => 'Цена дочернего объявления не может быть отрицательной.',
            'property_types.*.rooms.required' => 'Добавьте хотя бы одну комнату для дочернего объявления.',
            'property_types.*.rooms.array' => 'Комнаты должны быть переданы массивом.',
            'property_types.*.rooms.min' => 'Добавьте хотя бы одну комнату для дочернего объявления.',
            'property_types.*.rooms.*.id.exists' => 'Указанная комната не найдена.',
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
