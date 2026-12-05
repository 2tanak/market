<?php

namespace Modules\Adverts\Actions;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class UpdateAction
{
    protected Model $model;

    protected Request $request;

    protected $validator;

    public function __construct(Model $model, Request $request, $validator = null)
    {
        $this->model = $model;
        $this->request = $request;
        $this->validator = $validator;
    }

    public function run(): void
    {
        DB::transaction(function () {
            $validated = $this->validator
                ? $this->validator->validated()
                : $this->request->only(['ads_category_id', 'title', 'description', 'price', 'status', 'properties']);

            if (! $this->model->exists && empty($validated['user_id'])) {
                $validated['user_id'] = $this->request->user()?->id ?? auth()->id();
            }

            if (empty($validated['status'])) {
                $validated['status'] = $this->model->status ?: 'active';
            }

            if (! array_key_exists('description', $validated) || $validated['description'] === null) {
                $validated['description'] = '';
            }

            if ($this->model->exists && app()->getLocale() && app()->getLocale() !== env('APP_LOCALE')) {
                $this->model->relTrans()->updateOrCreate(
                    [
                        'lang' => $this->request->lang,
                        'transable_id' => $this->model->id,
                    ],
                    array_intersect_key($validated, array_flip(['title', 'description']))
                );

                $baseFields = array_diff_key($validated, array_flip(['title', 'description']));
                if (! empty($baseFields)) {
                    $this->model->fill($baseFields);
                    $this->model->save();
                }
            } else {
                $this->model->fill($validated);
                $this->model->save();
            }
        });
    }
}
