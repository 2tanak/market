<?php

use Illuminate\Support\Facades\Route;
use Modules\Adverts\Http\Controllers\Admin\AttributeController;
use Modules\Adverts\Http\Controllers\Admin\CategoryController;
use Modules\Adverts\Http\Controllers\Admin\AdvertsController;

//public
use Modules\Adverts\Http\Controllers\Public\CategoryController as Cat;

Route::group(['middleware' => ['auth.admin']], function () {
    Route::prefix('admin')->group(function () {
        Route::resource('adverts', AdvertsController::class);
        Route::resource('categories', CategoryController::class);
        Route::resource('attributes', AttributeController::class);
		
		
    });
	   //public
		Route::get('category', [Cat::class,'categories']);
	
});
