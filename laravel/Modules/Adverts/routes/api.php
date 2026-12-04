<?php

use Illuminate\Support\Facades\Route;
use Modules\Adverts\Http\Controllers\AdvertsController;
use Modules\Adverts\Http\Controllers\Api\CategoryAttributesController;

Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('categories/{category}/attributes', [CategoryAttributesController::class, 'attributes'])
        ->name('categories.attributes');

    Route::prefix('v1')->group(function () {
        Route::apiResource('adverts', AdvertsController::class)->names('adverts');
    });
});
