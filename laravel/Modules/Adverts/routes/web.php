<?php

use Illuminate\Support\Facades\Route;
use Modules\Adverts\Http\Controllers\Admin\AdvertsController;
use Modules\Adverts\Http\Controllers\Admin\AttributeController;
use Modules\Adverts\Http\Controllers\Admin\CategoryController;
use Modules\Adverts\Http\Controllers\Public\CategoryController as Cat;

// public
Route::get('category/{cat:slug}', [Cat::class, 'categories'])->name('adverts.category');

Route::group(['middleware' => ['auth.admin']], function () {
    Route::prefix('admin')->group(function () {
        Route::resource('adverts', AdvertsController::class);
        Route::resource('categories', CategoryController::class);
        Route::resource('attributes', AttributeController::class);
    });
});
