<?php

namespace Modules\Adverts\Model\RoomType;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Adverts\Model\ListingPropertyType\Model as ListingPropertyType;
use Modules\Entity\ModelParent;

class Model extends ModelParent
{
    protected $table = 'room_types';

    protected $fillable = [
        'name',
        'slug',
        'sort_order',
    ];

    protected $casts = [
        'sort_order' => 'integer',
    ];

    public function propertyTypes(): HasMany
    {
        return $this->hasMany(ListingPropertyType::class, 'room_type_id')
            ->orderBy('sort_order');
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
