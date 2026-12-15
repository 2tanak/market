<?php

namespace Modules\Auth\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Modules\Auth\Validations\ProfileValidation;

class ProfileController extends Controller
{
    public function avatar()
    {
        $user = auth()->user();
        Gate::authorize('viewProfile', $user);

        return view('auth::profile.avatar', [
            'title' => 'Профиль — Аватар',
            'user' => $user,
        ]);
    }

    public function updateAvatar(Request $request)
    {
        $user = auth()->user();
        Gate::authorize('updateProfile', $user);

        $request->validate(
            [
                'image' => ['required', 'image', 'mimes:jpeg,png,jpg,webp', 'min:5', 'max:5120'],
            ],
            [
                'image.required' => 'Выберите изображение для аватара.',
                'image.image' => 'Файл должен быть изображением.',
                'image.mimes' => 'Допустимые форматы: jpeg, png, jpg, webp.',
                'image.min' => 'Размер изображения слишком мал.',
                'image.max' => 'Изображение не должно превышать 5 МБ.',
            ]
        );

        $user->save();

        return redirect()
            ->route('admin.profile.avatar')
            ->with('success', 'Аватар успешно обновлён.');
    }

    public function edit()
    {
        $user = auth()->user();
        Gate::authorize('viewProfile', $user);

        return view('auth::profile.edit', [
            'title' => 'Профиль — Данные',
            'user' => $user,
        ]);
    }

    public function update(Request $request)
    {
        $user = auth()->user();
        Gate::authorize('updateProfile', $user);

        $validation = new ProfileValidation;

        $validated = Validator::make(
            $request->all(),
            $validation->rules($request->all(), $user->id),
            $validation->messages()
        )->validate();

        $user->fill($validated);
        $user->save();

        return redirect()
            ->route('admin.profile.edit')
            ->with('success', 'Данные профиля успешно обновлены.');
    }
}
