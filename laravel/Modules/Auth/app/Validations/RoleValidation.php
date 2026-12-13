<?php

namespace Modules\Auth\Validations;

use Illuminate\Validation\Rule;
use Modules\Admin\Validations\ValidationInterface;

class RoleValidation implements ValidationInterface
{
    public function rules(array $data, $id = null): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('roles', 'name')
                    ->where('guard_name', 'web')
                    ->ignore($id),
            ],
            'slug' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Укажите системное имя роли.',
            'name.max' => 'Имя роли не должно превышать 255 символов.',
            'name.unique' => 'Роль с таким именем уже существует.',
            'slug.max' => 'Описание (slug) не должно превышать 255 символов.',
        ];
    }
}
