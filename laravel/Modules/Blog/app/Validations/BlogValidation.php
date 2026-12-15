<?php

namespace Modules\Blog\Validations;

use Illuminate\Support\Facades\Storage;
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
            'image' => [
                'nullable',
                'image',
                'mimes:jpeg,png,jpg,webp',
                'min:5',
                'max:5120',
            ],
            'existing_slider_images' => ['nullable', 'array'],
            'existing_slider_images.*' => ['required', 'integer', 'exists:files,id'],
            'slider_images' => ['nullable', 'array'],
            'slider_images.*' => [
                'required',
                'string',
                'regex:/^temp\/sliders\/.+$/',
                function ($attribute, $value, $fail) {
                    if (Storage::disk('local')->exists($value)) {
                        $fileSizeInMb = Storage::disk('local')->size($value) / 1024 / 1024;
                        if ($fileSizeInMb > 5) {
                            $fail('The slider image exceeds the maximum allowed size of 5 MB.');
                        }
                    }
                },
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => 'Укажите заголовок статьи.',
            'title.max' => 'Заголовок не должен превышать 255 символов.',
            'description.required' => 'Заполните описание статьи.',
            'publish.in' => 'Недопустимое значение статуса публикации.',
            'image.max' => 'Главное изображение не должно превышать 5 МБ.',
            'slider_images.*.regex' => 'Некорректный путь временного файла слайдера.',
        ];
    }
}
