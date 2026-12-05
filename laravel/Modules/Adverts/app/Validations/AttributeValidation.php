<?php

namespace Modules\Adverts\Validations;

use Illuminate\Validation\Rule;
use Modules\Admin\Validations\ValidationInterface;

class AttributeValidation implements ValidationInterface
{
    public function rules(array $data, $id = null): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'nullable',
                'string',
                'max:100',
                'alpha_dash',
                Rule::unique('attributes', 'slug')->ignore($id),
            ],
            'type' => [
                'required',
                'string',
                Rule::in(['text', 'number', 'integer', 'select', 'checkbox']),
            ],
            'options' => [
                Rule::requiredIf(fn () => in_array($data['type'] ?? null, ['select', 'checkbox'], true)),
                'nullable',
                'array',
                'min:1',
            ],
            'options.*' => ['required', 'string', 'max:255', 'distinct'],
            'categories' => ['nullable', 'array'],
            'categories.*.ads_category_id' => ['required', 'exists:ads_categories,id'],
            'categories.*.is_required' => ['boolean'],
            'categories.*.sort_order' => ['integer', 'min:0', 'max:65535'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Укажите название атрибута.',
            'name.max' => 'Название атрибута не должно превышать 255 символов.',
            'slug.unique' => 'Атрибут с таким slug уже существует.',
            'slug.max' => 'Slug не должен превышать 100 символов.',
            'slug.alpha_dash' => 'Slug может содержать только буквы, цифры, дефис и нижнее подчёркивание.',
            'type.required' => 'Выберите тип поля атрибута.',
            'type.in' => 'Недопустимый тип атрибута.',
            'options.required' => 'Укажите хотя бы один вариант для выбранного типа атрибута.',
            'options.array' => 'Варианты списка должны быть переданы массивом.',
            'options.min' => 'Добавьте хотя бы один вариант.',
            'options.*.required' => 'Вариант списка не может быть пустым.',
            'options.*.max' => 'Вариант списка не должен превышать 255 символов.',
            'options.*.distinct' => 'Варианты списка не должны повторяться.',
            'categories.array' => 'Категории должны быть переданы массивом.',
            'categories.*.ads_category_id.required' => 'Укажите категорию.',
            'categories.*.ads_category_id.exists' => 'Выбранная категория не существует.',
            'categories.*.is_required.boolean' => 'Поле обязательности должно быть логическим значением.',
            'categories.*.sort_order.integer' => 'Порядок сортировки должен быть целым числом.',
            'categories.*.sort_order.min' => 'Порядок сортировки не может быть меньше 0.',
            'categories.*.sort_order.max' => 'Порядок сортировки не может превышать 65535.',
        ];
    }
}
