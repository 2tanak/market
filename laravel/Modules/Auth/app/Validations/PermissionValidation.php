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
                'regex:/^(create|view|update|delete)_[a-z][a-z0-9]*(_[a-z0-9]+)*$/',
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
            'name.regex' => 'Имя права должно начинаться с create_, view_, update_ или delete_ и содержать только латинские буквы в нижнем регистре, цифры и «_» (например: create_baran).',
            'name.unique' => 'Право с таким именем уже существует.',
            'slug.max' => 'Описание (slug) не должно превышать 255 символов.',
            'roles.*.exists' => 'Выбрана несуществующая роль.',
        ];
    }
}
