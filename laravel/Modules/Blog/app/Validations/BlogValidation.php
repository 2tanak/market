<?php

namespace Modules\Blog\Validations;

use Illuminate\Validation\Rule;
use Modules\Admin\Validations\ValidationInterface;

class BlogValidation implements ValidationInterface
{
    public function rules(array $data, $id = null): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'description' => ['required', 'string'],
            'publish' => ['nullable', Rule::in([0, 1, '0', '1'])],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Укажите заголовок статьи.',
            'title.max' => 'Заголовок не должен превышать 255 символов.',
            'description.required' => 'Заполните описание статьи.',
            'publish.in' => 'Недопустимое значение статуса публикации.',
        ];
    }
}
