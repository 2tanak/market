<?php

namespace Modules\Auth\Validations;

use Illuminate\Validation\Rule;
use Modules\Admin\Validations\ValidationInterface;

class PermissionValidation implements ValidationInterface
{
    public function rules(array $data, $id = null): array
    {
        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('permissions', 'name')
                    ->where('guard_name', 'web')
                    ->ignore($id),
            ],
            'slug' => ['nullable', 'string', 'max:255'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['integer', 'exists:roles,id'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'Укажите системное имя права.',
            'name.max' => 'Имя права не должно превышать 255 символов.',
            'name.unique' => 'Право с таким именем уже существует.',
            'slug.max' => 'Описание (slug) не должно превышать 255 символов.',
            'roles.*.exists' => 'Выбрана несуществующая роль.',
        ];
    }
}
