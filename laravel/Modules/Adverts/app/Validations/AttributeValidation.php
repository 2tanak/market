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
                'max:255',
                Rule::unique('attributes', 'slug')->ignore($id),
            ],
            'type' => ['required', 'string', 'in:text,number,integer,select,checkbox'],
            'options' => ['nullable'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Укажите название атрибута.',
            'name.max' => 'Название атрибута не должно превышать 255 символов.',
            'slug.unique' => 'Атрибут с таким slug уже существует.',
            'slug.max' => 'Slug не должен превышать 255 символов.',
            'type.required' => 'Выберите тип поля атрибута.',
            'type.in' => 'Недопустимый тип атрибута.',
        ];
    }
}
