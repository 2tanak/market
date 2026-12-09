<?php

namespace Modules\Adverts\Model\ListingPropertyType;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Adverts\Model\Listing\Model as Listing;
use Modules\Adverts\Model\ListingRoom\Model as ListingRoom;
use Modules\Adverts\Model\RoomType\Model as RoomType;
use Modules\Entity\ModelParent;

class Model extends ModelParent
{
    protected $table = 'listing_property_types';

    protected $fillable = [
        'listing_id',
        'room_type_id',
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

    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class, 'listing_id');
    }

    public function roomType(): BelongsTo
    {
        return $this->belongsTo(RoomType::class, 'room_type_id');
    }

    public function rooms(): HasMany
    {
        return $this->hasMany(ListingRoom::class, 'listing_property_type_id')
            ->orderBy('sort_order');
    }

    public function getNameSpace()
    {
        return __NAMESPACE__;
    }
}
