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
            $validated = $this->validator->validated();

            if (app()->getLocale() && app()->getLocale() != env('APP_LOCALE')) {
				
                $this->model->relTrans()->updateOrCreate(
                    [
                        'lang' => $this->request->lang,
                        'transable_id' => $this->model->id,
                    ],
                    $validated
                );
            } else {
                $this->saveMain($validated);
            }

            $this->afterSave();
        });
    }

    protected function saveMain(array $data)
    {
        $this->model->fill($data);
        $this->model->save();
    }

    protected function afterSave(): void {}
}
