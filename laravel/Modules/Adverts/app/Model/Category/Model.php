<?php

namespace Modules\Adverts\Model\Category;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Adverts\Model\Attribute\Model as Attribute;
use Modules\Adverts\Model\Listing\Model as Listing;
use Modules\Entity\ModelParent;

class Model extends ModelParent
{
    use Presenter;

    protected $table = 'ads_categories';

    protected $fillable = [
        'name',
        'slug',
        'parent_id',
    ];

    protected $filter_class = Filter::class;

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class, 'ads_category_id');
    }

    public function attributes(): BelongsToMany
    {
        return $this->belongsToMany(Attribute::class, 'attribute_category', 'ads_category_id', 'attribute_id')
            ->withPivot(['is_required', 'sort_order']);
    }

    public function getNameSpace()
    {
        return __NAMESPACE__;
    }
}
