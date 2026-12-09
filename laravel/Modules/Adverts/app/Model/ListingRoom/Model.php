<?php

namespace Modules\Adverts\Model\ListingRoom;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Modules\Adverts\Model\ListingPropertyType\Model as ListingPropertyType;
use Modules\Entity\Model\File\Model as File;
use Modules\Entity\ModelParent;

class Model extends ModelParent
{
    protected $table = 'listing_rooms';

    protected $fillable = [
        'listing_property_type_id',
        'name',
        'description',
        'num',
        'persons',
        'price',
        'sort_order',
    ];

    protected $casts = [
        'num' => 'integer',
        'persons' => 'integer',
        'price' => 'integer',
        'sort_order' => 'integer',
    ];

    public function propertyType(): BelongsTo
    {
        return $this->belongsTo(ListingPropertyType::class, 'listing_property_type_id');
    }

    public function files(): MorphMany
    {
        return $this->morphMany(File::class, 'fileable');
    }

    public function getNameAttribute($v)
    {
        return $this->getTransField('name', $v);
    }

    public function getDescriptionAttribute($v)
    {
        return $this->getTransField('description', $v);
    }

    public function getNameSpace()
    {
        return __NAMESPACE__;
    }
}
