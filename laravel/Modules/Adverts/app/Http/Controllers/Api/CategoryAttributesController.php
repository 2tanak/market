<?php

namespace Modules\Adverts\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\Adverts\Model\Category\Model as Category;

class CategoryAttributesController extends Controller
{
    public function attributes(Category $category): JsonResponse
    {
        $category->load('attributes');

        return response()->json([
            'data' => [
                'category_id' => $category->id,
                'attributes' => $category->attributes->map(fn ($attr) => [
                    'id' => $attr->id,
                    'name' => $attr->name,
                    'slug' => $attr->slug,
                    'type' => $attr->type,
                    'options' => $attr->options ?? [],
                ])->values(),
            ],
        ]);
    }
}
