<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\UnitController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\DashboardController;
use Illuminate\Support\Facades\Route;

// Sign-in, sign-out, two-step sign-in, and password changes are routed by
// Laravel Fortify. Run `php artisan route:list` to see them all.

Route::middleware('auth')->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::get('/account', [AccountController::class, 'show'])->name('account');
    Route::get('/account/two-step', [AccountController::class, 'twoStep'])
        ->middleware('password.confirm')
        ->name('account.two-step');

    // Admin → People and Units. The controllers check that the person is an administrator.
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::resource('users', UserController::class)->except(['show', 'destroy']);
        Route::post('users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
        Route::post('users/{user}/reactivate', [UserController::class, 'reactivate'])->name('users.reactivate');
        Route::post('users/{user}/reset-two-step', [UserController::class, 'resetTwoStep'])->name('users.reset-two-step');

        Route::resource('units', UnitController::class)->except(['show', 'destroy']);
        Route::post('units/{unit}/out-of-service', [UnitController::class, 'outOfService'])->name('units.out-of-service');
        Route::post('units/{unit}/return-to-service', [UnitController::class, 'returnToService'])->name('units.return-to-service');
    });
});
