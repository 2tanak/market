<?php

namespace Modules\Admin\Traits;

use Illuminate\Http\Request;

trait MainListMethod
{
    public function index(Request $request)
    {
        // Добавьте обратный слэш перед Throwable, чтобы обратиться к глобальному классу PHP

        $items = $this->def_model::filter($request)
            ->latest()
            ->paginate(env('PAGINATION_LIMIT', 5))
            ->withQueryString();

        $title = trans($this->title_path.'.index');

        return view($this->view_path.'.index', [
            'title' => $title,
            'ar_bread' => [
                route($this->route_path.'.index') => $title,
            ],
            'items' => $items,
        ]);
    }
}
