<?php

use Illuminate\Support\Facades\Route;
use Modules\Adverts\Http\Controllers\AttributeController;
use Modules\Adverts\Http\Controllers\CategoryController;
use Modules\Adverts\Http\Controllers\StartController;

Route::group(['middleware' => ['auth.admin']], function () {
    Route::prefix('admin')->group(function () {
        Route::resource('adverts', StartController::class);
        Route::resource('categories', CategoryController::class);
        Route::resource('attributes', AttributeController::class);
    });
});
