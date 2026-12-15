<?php

namespace Modules\Adverts\Validations;

use Illuminate\Validation\Rule;
use Modules\Admin\Validations\ValidationInterface;
use Modules\Adverts\Model\Category\Model as Category;
use Modules\Adverts\Model\Listing\Model as Listing;

class AdvertsValidation implements ValidationInterface
{
    public function rules(array $data, $id = null): array
    {
        $rules = [
            'title' => ['required', 'string', 'max:255'],
            'ads_category_id' => [
                'required',
                'integer',
                'exists:ads_categories,id',
                function ($attribute, $value, $fail) use ($id) {
                    if (! $id || (int) $value === 3) {
                        return;
                    }

                    $listing = Listing::find($id);
                    if (
                        $listing
                        && (int) $listing->ads_category_id === 3
                        && ($listing->features()->exists() || $listing->propertyTypes()->exists())
                    ) {
                        $fail('Нельзя сменить категорию «Недвижимость», пока у объявления есть привязанные удобства или типы размещения.');
                    }
                },
            ],
            'price' => ['required', 'numeric', 'min:0'],
            'status' => ['required', 'string', Rule::in(['active', 'inactive', 'sold'])],
            'description' => ['nullable', 'string'],
            'properties' => ['nullable', 'array'],
            'image' => [
                'nullable',
                'image',
                'mimes:jpeg,png,jpg,webp',
                'min:5',
                'max:5120',
            ],
        ];

        if (! empty($data['ads_category_id']) && is_numeric($data['ads_category_id'])) {
            $category = Category::with('attributes')->find((int) $data['ads_category_id']);

            if ($category) {
                foreach ($category->attributes as $attribute) {
                    $isRequired = (bool) ($attribute->pivot?->is_required ?? false);
                    $attrRules = [$isRequired ? 'required' : 'nullable'];

                    match ($attribute->type) {
                        'text' => array_push($attrRules, 'string', 'max:255'),
                        'number' => array_push($attrRules, 'numeric'),
                        'integer' => array_push($attrRules, 'integer'),
                        'select' => array_push(
                            $attrRules,
                            'string',
                            Rule::in(is_array($attribute->options) ? $attribute->options : [])
                        ),
                        default => null,
                    };

                    $rules['properties.' . $attribute->slug] = $attrRules;
                }
            }
        }

        return $rules;
    }

    public function messages(): array
    {
        return [
            'ads_category_id.required' => 'Выберите категорию объявления.',
            'ads_category_id.exists' => 'Выбранная категория не найдена.',
            'title.required' => 'Укажите заголовок объявления.',
            'title.max' => 'Заголовок не должен превышать 255 символов.',
            'price.required' => 'Укажите цену.',
            'price.numeric' => 'Цена должна быть числом.',
            'price.min' => 'Цена не может быть отрицательной.',
            'status.required' => 'Выберите статус объявления.',
            'status.in' => 'Недопустимый статус объявления.',
            'properties.array' => 'Характеристики должны быть переданы массивом.',
            'image.max' => 'Главное изображение не должно превышать 5 МБ.',
        ];
    }
}
