<?php

namespace Modules\Adverts\Http\Controllers\Admin\Extends\Action;

use Modules\Adverts\Actions\Category\UpdateAction as BaseUpdateAction;

class CategoryUpdateAction extends BaseUpdateAction
{
    public function run(): void
    {
        parent::run();

        $attributeIds = $this->request->attribute_ids ?? $this->request->input('attributes', []);

        $this->model->attributes()->sync(is_array($attributeIds) ? $attributeIds : []);
    }
}
