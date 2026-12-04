<?php

namespace Modules\Adverts\Model\Attribute;

trait Presenter
{
    public function getNameAttribute($v)
    {
        return $this->getTransField('name', $v);
    }
}
