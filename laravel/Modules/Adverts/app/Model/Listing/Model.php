<?php

namespace Modules\Adverts\Model\Listing;

use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Modules\Adverts\Events\ListingSaving;
use Modules\Adverts\Model\Category\Model as Category;
use Modules\Adverts\Model\Feature\Model as Feature;
use Modules\Adverts\Model\ListingRoom\Model as ListingRoom;
use Modules\Adverts\Model\RoomType\Model as RoomType;
use Modules\Entity\Model\File\Model as File;
use Modules\Entity\ModelParent;

class Model extends ModelParent
{
    use Presenter;

    protected $table = 'listings';

    protected $fillable = [
        'id',
        'parent_id',
        'user_id',
        'ads_category_id',
        'room_type_id',
        'title',
        'description',
        'price',
        'status',
        'sort_order',
        'properties',
    ];

    protected $casts = [
        'parent_id' => 'integer',
        'room_type_id' => 'integer',
        'price' => 'integer',
        'sort_order' => 'integer',
        'properties' => 'array',
    ];

    protected $filter_class = Filter::class;

    protected $dispatchesEvents = [
        'saved' => ListingSaving::class,
    ];

    protected static function booted(): void
    {
        static::saving(function (self $listing) {
            if (! $listing->exists && empty($listing->user_id)) {
                $listing->user_id = auth()->id();
            }

            if ($listing->description === null) {
                $listing->description = '';
            }
        });
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class, 'ads_category_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function files(): MorphMany
    {
        return $this->morphMany(File::class, 'fileable');
    }

    public function features(): BelongsToMany
    {
        return $this->belongsToMany(Feature::class, 'feature_listing', 'listing_id', 'feature_id')
            ->orderBy('sort_order');
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')
            ->orderBy('sort_order');
    }

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class, 'room_type_id');
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(ListingRoom::class, 'listing_id')
            ->orderBy('sort_order');
    }

    public function hasCategoryDependencies(): bool
    {
        return $this->features()->exists() || $this->children()->exists();
    }

    public function transable(): MorphTo
    {
        return $this->morphTo();
    }
	
	public function setPropertiesAttribute($value)
{
    if (is_array($value)) {
        $filtered = [];

        foreach ($value as $key => $val) {
            // 1. Пропускаем пустые строки и null
            if ($val === null || $val === '') {
                continue;
            }

            // 2. Если значение состоит только из цифр (как year или storage) — убираем кавычки намертво
            if (is_numeric($val) && preg_match('/^\d+$/', $val)) {
                $val = (int) $val;
            }

            $filtered[$key] = $val;
        }

        // Записываем в базу уже чистый, типизированный массив
        $this->attributes['properties'] = json_encode($filtered);
    } else {
        $this->attributes['properties'] = $value;
    }
}
	
	
	
}
