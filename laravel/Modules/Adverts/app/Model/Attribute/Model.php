<?php

namespace Modules\Adverts\Model\Attribute;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;
use Modules\Adverts\Model\Category\Model as Category;
use Modules\Entity\ModelParent;

class Model extends ModelParent
{
    use Presenter;

    protected $table = 'attributes';

    public const DEFAULT_SLUGS = [
        'year' => 'Год',
        'release_form' => 'Форма выпуска',
		'rooms' => 'Количество комнат',
		'storage' => 'Объем памяти',
        'model' => 'Модель',
		'brand'=> 'Бренд / Марка',
		'condition'=> 'Состояние',
		'ram'=> 'Оперативная память',
		'skin_type'=> 'Тип кожи',
		'volume'=> 'Объём в мл',
		'gender'=> 'мужчина/женщина',
		'deal_type'=> 'Тип сделки (Продажа / Аренда)',
		'property_type'=> 'Тип недвижимости (Квартира / Дом /',
		'area²'=> 'Площадь в м²',
		'floor'=> 'Этаж',
		
    ];

    protected $fillable = [
        'name',
        'slug',
        'options',
        'type',
    ];

    protected $casts = [
        'options' => 'array',
    ];

    protected $filter_class = Filter::class;

    public function setSlugAttribute(?string $value): void
    {
        if ($value === null) {
            $this->attributes['slug'] = null;

            return;
        }

        $value = trim($value);
        if ($value === '') {
            $this->attributes['slug'] = '';

            return;
        }

        if (preg_match('/[\p{Cyrillic}]/u', $value)) {
            $value = Str::slug($value, '_');
        }

        $this->attributes['slug'] = $value;
    }

    public function setOptionsAttribute(mixed $value): void
    {
        if ($value === null || $value === '') {
            $this->attributes['options'] = null;

            return;
        }

        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $items = (json_last_error() === JSON_ERROR_NONE && is_array($decoded))
                ? $decoded
                : (preg_split('/[\r\n,]+/', $value) ?: []);
        } elseif (is_array($value)) {
            $items = $value;
        } else {
            $this->attributes['options'] = null;

            return;
        }

        $cleaned = array_values(array_filter(
            array_map(static fn ($item) => trim((string) $item), $items),
            static fn ($item) => $item !== ''
        ));

        $this->attributes['options'] = empty($cleaned)
            ? null
            : json_encode($cleaned, JSON_UNESCAPED_UNICODE);
    }

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'attribute_category', 'attribute_id', 'ads_category_id');
    }

    public function getNameSpace()
    {
        return __NAMESPACE__;
    }
}
