<?php

namespace Modules\Adverts\Model\FeatureCategory;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Adverts\Model\Feature\Model as Feature;
use Modules\Entity\ModelParent;

class Model extends ModelParent
{
    protected $table = 'feature_categories';

    protected $fillable = [
        'name',
        'slug',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    public function features(): HasMany
    {
        return $this->hasMany(Feature::class, 'feature_category_id')
            ->orderBy('sort_order')
            ->orderBy('name');
    }

    public function getNameAttribute($v)
    {
        return $this->getTransField('name', $v);
    }

    public function getNameSpace()
    {
        return __NAMESPACE__;
    }
}
