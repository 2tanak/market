<?php

namespace Modules\Adverts\Http\Controllers\Admin\Extends\Action;

use Illuminate\Support\Facades\Storage;
use Modules\Entity\Actions\Base\DeleteAction as BaseDeleteAction;

class AdvertDeleteAction extends BaseDeleteAction
{
    public function run(): void
    {
        if (method_exists($this->model, 'files')) {
            foreach ($this->model->files as $file) {
                Storage::disk($file->disk ?? 'public')->delete(array_filter([
                    $file->small_path ?? null,
                    $file->medium_path ?? null,
                    $file->large_path ?? null,
                ]));
            }
            $this->model->files()->delete();
        }

        if (method_exists($this->model, 'relTrans')) {
            $this->model->relTrans()->delete();
        }

        if (method_exists($this->model, 'features')) {
            $this->model->features()->detach();
        }

        if (method_exists($this->model, 'propertyTypes')) {
            $this->model->propertyTypes()->delete();
        }

        parent::run();
    }
}
