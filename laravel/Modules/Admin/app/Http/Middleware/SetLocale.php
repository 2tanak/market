<?php

namespace Modules\Admin\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\View;
use Modules\Entity\Model\SysLang\SysLang;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $lang = $request->get('lang');

        if ($lang && array_key_exists($lang, SysLang::getAr())) {
            session(['locale' => $lang]);
        }

        $locale = session('locale', config('app.locale'));

        app()->setLocale($locale);
        View::share('lang', $locale);

        return $next($request);
    }
}
