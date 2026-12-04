<?php

namespace Modules\Adverts\Actions\Attribute;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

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
        if (method_exists($this->model, 'categories')) {
            $this->model->categories()->detach();
        }

        if (method_exists($this->model, 'relTrans')) {
            $this->model->relTrans()->delete();
        }

        $this->model->delete();
    }
}
