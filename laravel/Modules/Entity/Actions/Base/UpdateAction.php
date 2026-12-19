<?php

namespace Modules\Entity\Actions\Base;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UpdateAction
{
    protected $model;

    protected $validator;

    protected $request;

    public function __construct(Model $model, Request $request, $validator)
    {
        $this->model = $model;
        $this->validator = $validator;
        $this->request = $request;
    }

    public function run()
    {
        DB::transaction(function () {
            $this->saveMain($this->validator->validated());

            $this->afterSave();
        });
    }

    protected function saveMain(array $data, ?Model $model = null): Model
    {
        $target = $model ?? $this->model;

        if ($target->exists && app()->getLocale() && app()->getLocale() != env('APP_LOCALE')) {
            $target->relTrans()->updateOrCreate(
                [
                    'lang' => $this->request->lang,
                    'transable_id' => $target->id,
                ],
                $data
            );
        } else {
            $target->fill($data);
            $target->save();
        }

        return $target;
    }

    protected function afterSave(): void {}
}
