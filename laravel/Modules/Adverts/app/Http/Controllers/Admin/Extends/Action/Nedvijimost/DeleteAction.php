<?php

namespace Modules\Adverts\Http\Controllers\Admin\Extends\Action\Nedvijimost;

use Modules\Adverts\Http\Controllers\Admin\Extends\Action\AdvertDeleteAction;

class DeleteAction extends AdvertDeleteAction
{
    public function run(): void
    {
        foreach ($this->model->children as $child) {
            (new self($child, $this->request))->run();
        }

        if ($this->model->features()->exists()) {
            $this->model->features()->detach();
        }

        parent::run();
    }
}
