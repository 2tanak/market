<?php

namespace Modules\Adverts\Actions\Category;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Adverts\Model\Category\Model as Category;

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
                : $this->request->only(['name', 'slug', 'parent_id', 'attributes']);

            $attributeIds = $validated['attributes'] ?? [];
            unset($validated['attributes']);

            if (array_key_exists('parent_id', $validated) && $validated['parent_id'] === '') {
                $validated['parent_id'] = null;
            }

            if (empty($validated['slug'])) {
                $validated['slug'] = $this->generateUniqueSlug($validated['name'] ?? 'category');
            }

            if ($this->model->exists && app()->getLocale() && app()->getLocale() !== env('APP_LOCALE')) {
                $this->model->relTrans()->updateOrCreate(
                    [
                        'lang' => $this->request->lang,
                        'transable_id' => $this->model->id,
                    ],
                    array_intersect_key($validated, array_flip(['name']))
                );

                $baseFields = array_diff_key($validated, array_flip(['name']));
                if (! empty($baseFields)) {
                    $this->model->fill($baseFields);
                    $this->model->save();
                }
            } else {
                $this->model->fill($validated);
                $this->model->save();
            }

            if (method_exists($this->model, 'attributes')) {
                $this->model->attributes()->sync($attributeIds);
            }
        });
    }

    protected function generateUniqueSlug(string $name): string
    {
        $baseSlug = Str::slug($name);
        if ($baseSlug === '') {
            $baseSlug = 'category';
        }

        $slug = $baseSlug;
        $suffix = 2;

        while (
            Category::where('slug', $slug)
                ->when($this->model->exists, fn ($query) => $query->where('id', '!=', $this->model->id))
                ->exists()
        ) {
            $slug = $baseSlug.'-'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
