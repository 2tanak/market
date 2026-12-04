<?php

namespace Modules\Adverts\Validations;

use Modules\Admin\Validations\ValidationInterface;

class AdvertsValidation implements ValidationInterface
{
    public function rules(array $data, $id = null): array
    {
        return [
            'ads_category_id' => ['required', 'integer', 'exists:ads_categories,id'],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'price' => ['required', 'integer', 'min:0'],
            'status' => ['nullable', 'string', 'in:active,inactive,sold'],
            'properties' => ['nullable', 'array'],
        ];
    }

    public function messages(): array
    {
        return [
            'ads_category_id.required' => 'Выберите категорию объявления.',
            'ads_category_id.exists' => 'Выбранная категория не найдена.',
            'title.required' => 'Укажите заголовок объявления.',
            'title.max' => 'Заголовок не должен превышать 255 символов.',
            'description.required' => 'Введите описание объявления.',
            'price.required' => 'Укажите цену.',
            'price.integer' => 'Цена должна быть целым числом.',
            'price.min' => 'Цена не может быть отрицательной.',
            'status.in' => 'Недопустимый статус объявления.',
        ];
    }
}
