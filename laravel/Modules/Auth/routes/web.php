<?php

use Illuminate\Support\Facades\Route;
use Modules\Auth\Http\Controllers\AuthController;
use Modules\Auth\Http\Controllers\PermissionsController;
use Modules\Auth\Http\Controllers\ProfileController;
use Modules\Auth\Http\Controllers\RolesController;
use Modules\Auth\Http\Controllers\UserController;

Route::middleware(['auth', 'verified'])->group(function () {
    Route::resource('auths', AuthController::class)->names('auth');
});
Route::group(['middleware' => ['web']], function () {
    Route::get('login', [AuthController::class, 'index'])->name('login');

    Route::post('check', [AuthController::class, 'check_login'])->name('check_login');

    Route::get('registration', [AuthController::class, 'showRegistrationForm'])->name('registration');

    Route::post('registration', [AuthController::class, 'registration'])->name('registration.store');

    Route::any('logout', [AuthController::class, 'logout'])->name('admin_logout');
});

Route::group(['middleware' => ['auth.admin']], function () {
    Route::resource('user', UserController::class);

    Route::resource('role', RolesController::class);
    Route::resource('permission', PermissionsController::class);

    Route::prefix('admin')->group(function () {
        Route::get('profile/avatar', [ProfileController::class, 'avatar'])->name('admin.profile.avatar');
        Route::put('profile/avatar', [ProfileController::class, 'updateAvatar'])->name('admin.profile.avatar.update');
        Route::get('profile/edit', [ProfileController::class, 'edit'])->name('admin.profile.edit');
        Route::put('profile/edit', [ProfileController::class, 'update'])->name('admin.profile.update');
    });
});
