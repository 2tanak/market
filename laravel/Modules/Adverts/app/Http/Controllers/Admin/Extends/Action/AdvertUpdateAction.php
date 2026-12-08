<?php

namespace Modules\Adverts\Http\Controllers\Admin\Extends\Action;

use Modules\Entity\Actions\Base\UpdateAction as BaseUpdateAction;

class AdvertUpdateAction extends BaseUpdateAction
{
    public function run(): void
    {
        if (! $this->model->exists && empty($this->model->user_id)) {
            $this->model->user_id = $this->request->user()?->id ?? auth()->id();
        }

        if ($this->validator && method_exists($this->validator, 'getData') && method_exists($this->validator, 'setData')) {
            $data = $this->validator->getData();
            if (! array_key_exists('description', $data) || $data['description'] === null) {
                $data['description'] = '';
                $this->validator->setData($data);
            }
        }

        parent::run();

        $validated = $this->validator ? $this->validator->validated() : [];
        $featureIds = $validated['features'] ?? $this->request->input('features', []);
        $categoryId = (int) ($validated['ads_category_id'] ?? $this->model->ads_category_id);

        if ($categoryId === 3) {
            $this->model->features()->sync(is_array($featureIds) ? $featureIds : []);
        } else {
            $this->model->features()->detach();
        }
    }
}
