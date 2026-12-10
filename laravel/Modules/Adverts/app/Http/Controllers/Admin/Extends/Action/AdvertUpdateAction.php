<?php

namespace Modules\Adverts\Http\Controllers\Admin\Extends\Action;

use Modules\Entity\Actions\Base\UpdateAction as BaseUpdateAction;

class AdvertUpdateAction extends BaseUpdateAction
{
    public function run(): void
    {
        parent::run();

        $validated = $this->validator ? $this->validator->validated() : [];
        $featureIds = $validated['features'] ?? $this->request->input('features', []);
        $categoryId = (int) ($validated['ads_category_id'] ?? $this->model->ads_category_id);

        if ($categoryId === 3) {
            $this->model->features()->sync(is_array($featureIds) ? $featureIds : []);
        } else {
            $this->model->features()->detach();
            $this->model->propertyTypes()->delete();
        }
    }
}
