<?php

namespace Modules\Adverts\Model\Attribute;

use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Modules\Adverts\Model\Category\Model as Category;
use Modules\Entity\ModelParent;

class Model extends ModelParent
{
    use Presenter;

    protected $table = 'attributes';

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

    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'attribute_category', 'attribute_id', 'ads_category_id');
    }

    public function getNameSpace()
    {
        return __NAMESPACE__;
    }
}
