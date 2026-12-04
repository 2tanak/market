<?php

namespace Modules\Adverts\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class DeleteAction
{
    protected Model $model;

    protected Request $request;

    public function __construct(Model $model, Request $request)
    {
        $this->model = $model;
        $this->request = $request;
    }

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

        $this->model->delete();
    }
}
