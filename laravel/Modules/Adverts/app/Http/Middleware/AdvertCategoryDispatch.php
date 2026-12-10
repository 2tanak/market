<?php

namespace Modules\Adverts\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Adverts\Http\Controllers\Admin\AdvertsController;
use Modules\Adverts\Http\Controllers\Admin\Extends\Controllers\NedvijimostController;
use Symfony\Component\HttpFoundation\Response;

class AdvertCategoryDispatch
{
    private const CONTROLLERS = [
        3 => NedvijimostController::class,
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $route = $request->route();
        $advert = $route?->parameter('advert');
        $categoryId = (int) ($request->input('ads_category_id') ?: $advert?->ads_category_id);
        $controller = self::CONTROLLERS[$categoryId] ?? AdvertsController::class;

        if ($route) {
            $route->uses($controller . '@' . $route->getActionMethod());
            $route->flushController();
        }

        return $next($request);
    }
}
