<?php

use Illuminate\Support\Facades\Route;
use Modules\Adverts\Http\Controllers\Admin\AdvertsController;
use Modules\Adverts\Http\Controllers\Admin\AttributeController;
use Modules\Adverts\Http\Controllers\Admin\CategoryController;
use Modules\Adverts\Http\Controllers\Admin\Extends\Controllers\NedvijimostController;
use Modules\Adverts\Http\Controllers\Public\CategoryController as Cat;
use Modules\Adverts\Http\Controllers\Public\ListingController;
use Modules\Adverts\Http\Middleware\AdvertCategoryDispatch;

// public
Route::get('categories/{cat:slug}', [Cat::class, 'categories'])->name('adverts.category');
Route::get('advert/{listing}', [ListingController::class, 'show'])->name('advert');

Route::group(['middleware' => ['auth.admin']], function () {
    Route::prefix('admin')->group(function () {
        Route::resource('adverts', AdvertsController::class)
            ->middleware(AdvertCategoryDispatch::class);

        // Специализированные маршруты по категориям объявлений
        Route::group([], function () {
            Route::delete('nedvijimost/rooms/{room}', [NedvijimostController::class, 'destroyRoom'])
                ->name('nedvijimost.rooms.destroy');
            Route::resource('nedvijimost', NedvijimostController::class);
        });

        Route::resource('categories', CategoryController::class);
        Route::resource('attributes', AttributeController::class);
    });
});
