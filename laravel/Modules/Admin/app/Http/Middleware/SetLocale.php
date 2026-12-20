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
        $available = SysLang::getAr();
        $lang = $request->get('lang') ?: $request->header('X-Locale');
        $hasSession = $request->hasSession();

        if ($lang && array_key_exists($lang, $available)) {
            if ($hasSession && $request->filled('lang')) {
                $request->session()->put('locale', $lang);
            }
            $locale = $lang;
        } elseif ($hasSession) {
            $locale = $request->session()->get('locale', config('app.locale'));
        } else {
            $locale = config('app.locale');
        }

        app()->setLocale($locale);
        View::share('lang', $locale);

        return $next($request);
    }
}
