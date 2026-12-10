<?php

namespace Modules\Adverts\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;
use Modules\Adverts\Model\Attribute\Model as AttributeModel;
use Modules\Adverts\Model\Category\Model as CategoryModel;
use Modules\Adverts\Model\Listing\Model;

class RouteServiceProvider extends ServiceProvider
{
    protected string $name = 'Adverts';

    /**
     * Called before routes are registered.
     *
     * Register any model bindings or pattern based filters.
     */
    public function boot(): void
    {
        Route::model('advert', Model::class);
        Route::model('nedvijimost', Model::class);
        Route::model('category', CategoryModel::class);
        Route::model('attribute', AttributeModel::class);
        parent::boot();
    }

    /**
     * Define the routes for the application.
     */
    public function map(): void
    {
        $this->mapApiRoutes();
        $this->mapWebRoutes();
    }

    /**
     * Define the "web" routes for the application.
     *
     * These routes all receive session state, CSRF protection, etc.
     */
    protected function mapWebRoutes(): void
    {
        Route::middleware('web')->group(module_path($this->name, '/routes/web.php'));
    }

    /**
     * Define the "api" routes for the application.
     *
     * These routes are typically stateless.
     */
    protected function mapApiRoutes(): void
    {
        Route::middleware('api')->prefix('api')->name('api.')->group(module_path($this->name, '/routes/api.php'));
    }
}
