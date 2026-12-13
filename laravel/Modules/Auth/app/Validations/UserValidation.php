<?php

namespace Modules\Auth\Validations;

use Illuminate\Validation\Rule;
use Modules\Admin\Validations\ValidationInterface;

class UserValidation implements ValidationInterface
{
    public function rules(array $data, $id = null): array
    {
        $rules = [
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore($id),
            ],
            'first_name' => ['required', 'string', 'max:255'],
            'last_name' => ['nullable', 'string', 'max:255'],
            'name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'blocked' => ['nullable', 'in:0,1'],
            'roles' => ['nullable', 'array'],
            'roles.*' => ['integer', 'exists:roles,id'],
        ];

        if ($id === null) {
            $rules['password'] = ['required', 'string', 'min:6', 'confirmed'];
        } elseif (! empty($data['password'])) {
            $rules['password'] = ['string', 'min:6', 'confirmed'];
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'email.required' => 'Укажите email пользователя.',
            'email.email' => 'Укажите корректный email.',
            'email.unique' => 'Пользователь с таким email уже существует.',
            'first_name.required' => 'Укажите имя пользователя.',
            'first_name.max' => 'Имя не должно превышать 255 символов.',
            'last_name.max' => 'Фамилия не должна превышать 255 символов.',
            'phone.max' => 'Телефон не должен превышать 32 символа.',
            'blocked.in' => 'Некорректный статус пользователя.',
            'roles.*.exists' => 'Выбрана несуществующая роль.',
            'password.required' => 'Укажите пароль.',
            'password.min' => 'Пароль должен содержать не менее 6 символов.',
            'password.confirmed' => 'Пароли не совпадают.',
        ];
    }
}
