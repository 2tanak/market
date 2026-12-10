<?php

namespace Modules\Adverts\Http\Controllers\Admin\Extends\Action;

use Modules\Entity\Actions\Base\UpdateAction as BaseUpdateAction;

class AdvertUpdateAction extends BaseUpdateAction
{
    public function run(): void
    {
        parent::run();

        $this->model->features()->sync($this->request->input('features', []));
    }
}
