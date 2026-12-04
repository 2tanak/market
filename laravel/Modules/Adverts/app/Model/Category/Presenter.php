<?php

namespace Modules\Adverts\Model\Category;

use Modules\Adverts\Model\Attribute\Model as Attribute;

trait Presenter
{
    public function getNameAttribute($v)
    {
        return $this->getTransField('name', $v);
    }

    public function get_attr(): array
    {
        return Attribute::orderBy('name')->pluck('name', 'id')->toArray();
    }
}
