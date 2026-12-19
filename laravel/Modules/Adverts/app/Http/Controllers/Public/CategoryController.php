<?php

namespace Modules\Adverts\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Modules\Adverts\Model\Category\Model as Category;
use Modules\Adverts\Model\Listing\Model as Listing;

class CategoryController extends Controller
{
    public function categories(Request $request, Category $cat): View
    {
        $items = Listing::filter($request)
            ->where('ads_category_id', $cat->id)
            ->whereNull('parent_id')
            ->with([
                'files' => fn ($q) => $q->where('description', 'avatar'),
                'children.files' => fn ($q) => $q->where('description', 'slider'),
            ])
            ->latest()
            ->paginate(20)
            ->withQueryString();
			
			

        return view('adverts::public.category', [
            'category' => $cat,
            'items' => $items,
			 'ar_bread' => [
                '' => $cat->name,
            ],
        ]);
    }
	
	
	
	
	
	
}
