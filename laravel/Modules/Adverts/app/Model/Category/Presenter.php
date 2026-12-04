<?php

namespace Modules\Adverts\Model\Category;

trait Presenter
{
    public function getNameAttribute($v)
    {
        return $this->getTransField('name', $v);
    }
}
