<?php

namespace Modules\Adverts\Validations;

use Illuminate\Validation\Rule;
use Modules\Admin\Validations\ValidationInterface;

class CategoryValidation implements ValidationInterface
{
    public function rules(array $data, $id = null): array
    {
        $parentRules = ['nullable', 'integer', 'exists:ads_categories,id'];

        if ($id !== null) {
            $parentRules[] = Rule::notIn([$id]);
        }

        return [
            'name' => ['required', 'string', 'max:255'],
            'slug' => [
                'nullable',
                'string',
                'max:255',
                Rule::unique('ads_categories', 'slug')->ignore($id),
            ],
            'parent_id' => $parentRules,
            'attribute_ids' => ['nullable', 'array'],
            'attribute_ids.*' => ['integer', 'exists:attributes,id'],
            'attributes' => ['nullable', 'array'],
            'attributes.*' => ['integer', 'exists:attributes,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Укажите название категории.',
            'name.max' => 'Название категории не должно превышать 255 символов.',
            'slug.unique' => 'Категория с таким slug уже существует.',
            'slug.max' => 'Slug не должен превышать 255 символов.',
            'parent_id.exists' => 'Выбранная родительская категория не найдена.',
            'parent_id.not_in' => 'Категория не может быть родительской сама для себя.',
            'attribute_ids.*.exists' => 'Выбран несуществующий атрибут.',
            'attributes.*.exists' => 'Выбран несуществующий атрибут.',
        ];
    }
}
