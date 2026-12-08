<?php

namespace Modules\Adverts\Model\Feature;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Modules\Adverts\Model\FeatureCategory\Model as FeatureCategory;
use Modules\Adverts\Model\Listing\Model as Listing;
use Modules\Entity\ModelParent;

class Model extends ModelParent
{
    protected $table = 'features';

    protected $fillable = [
        'feature_category_id',
        'name',
        'slug',
        'picture',
        'in_card',
        'sort_order',
    ];

    protected $casts = [
        'in_card' => 'boolean',
        'sort_order' => 'integer',
    ];

    public function category(): BelongsTo
    {
        return $this->belongsTo(FeatureCategory::class, 'feature_category_id');
    }

    public function listings(): BelongsToMany
    {
        return $this->belongsToMany(Listing::class, 'feature_listing', 'feature_id', 'listing_id');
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
