<?php

namespace Modules\Adverts\Actions\Attribute;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Adverts\Model\Attribute\Model as Attribute;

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
                : $this->request->only(['name', 'slug', 'type', 'options']);

            if (empty($validated['slug'])) {
                $validated['slug'] = $this->generateUniqueSlug($validated['name'] ?? 'attribute');
            } elseif (preg_match('/[\p{Cyrillic}]/u', (string) $validated['slug'])) {
                $validated['slug'] = $this->generateUniqueSlug((string) $validated['slug']);
            }

            $validated['options'] = $this->normalizeOptions(
                $validated['options'] ?? null,
                $validated['type'] ?? null
            );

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
        });
    }

    protected function normalizeOptions(mixed $rawOptions, ?string $type): ?array
    {
        if (! in_array($type, ['select', 'checkbox'], true) || $rawOptions === null || $rawOptions === '') {
            return null;
        }

        if (is_array($rawOptions)) {
            $items = array_values(array_filter(
                array_map(static fn ($item) => trim((string) $item), $rawOptions),
                static fn ($item) => $item !== ''
            ));

            return empty($items) ? null : $items;
        }

        $parts = preg_split('/[\r\n,]+/', (string) $rawOptions) ?: [];
        $items = array_values(array_filter(
            array_map(static fn ($item) => trim($item), $parts),
            static fn ($item) => $item !== ''
        ));

        return empty($items) ? null : $items;
    }

    protected function generateUniqueSlug(string $name): string
    {
        $baseSlug = Str::slug($name, '_');
        if ($baseSlug === '') {
            $baseSlug = 'attribute';
        }

        $slug = $baseSlug;
        $suffix = 2;

        while (
            Attribute::where('slug', $slug)
                ->when($this->model->exists, fn ($query) => $query->where('id', '!=', $this->model->id))
                ->exists()
        ) {
            $slug = $baseSlug.'_'.$suffix;
            $suffix++;
        }

        return $slug;
    }
}
