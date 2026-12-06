<?php

namespace Modules\Adverts\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\View\View;

class CategoryController extends Controller
{
    public function categories(): View
    {
        return view('adverts::public.category');
    }
}
