<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\Admin\ChecklistController;
use App\Http\Controllers\Admin\UnitController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MileageController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\TruckCheckController;
use Illuminate\Support\Facades\Route;

// Sign-in, sign-out, two-step sign-in, and password changes are routed by
// Laravel Fortify. Run `php artisan route:list` to see them all.

Route::middleware('auth')->group(function () {
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::get('/account', [AccountController::class, 'show'])->name('account');
    Route::get('/account/two-step', [AccountController::class, 'twoStep'])
        ->middleware('password.confirm')
        ->name('account.two-step');

    // Truck checks. Everyone completes them; supervisors see the list and
    // review deficiencies. There are no edit or delete routes: a submitted
    // check is locked. The controller checks who can do what.
    Route::get('truck-checks', [TruckCheckController::class, 'index'])->name('truck-checks.index');
    Route::get('truck-checks/create', [TruckCheckController::class, 'create'])->name('truck-checks.create');
    Route::post('truck-checks', [TruckCheckController::class, 'store'])->name('truck-checks.store');
    Route::get('truck-checks/{truckCheck}', [TruckCheckController::class, 'show'])->name('truck-checks.show');
    Route::post('truck-checks/{truckCheck}/review', [TruckCheckController::class, 'review'])->name('truck-checks.review');

    // Run mileage. Everyone enters it; supervisors see the list and correct
    // entries with a reason; administrators remove a run logged twice. There
    // are no edit or delete routes: a saved entry changes only by a
    // correction, which keeps the values before and after, and a removed
    // duplicate keeps its row. The controller checks who can do what.
    Route::get('mileage', [MileageController::class, 'index'])->name('mileage.index');
    Route::get('mileage/create', [MileageController::class, 'create'])->name('mileage.create');
    Route::post('mileage', [MileageController::class, 'store'])->name('mileage.store');
    Route::get('mileage/{mileageEntry}', [MileageController::class, 'show'])->name('mileage.show');
    Route::get('mileage/{mileageEntry}/correct', [MileageController::class, 'editCorrection'])->name('mileage.correct');
    Route::post('mileage/{mileageEntry}/correct', [MileageController::class, 'correct'])->name('mileage.correct.store');
    Route::get('mileage/{mileageEntry}/remove', [MileageController::class, 'editRemoval'])->name('mileage.remove');
    Route::post('mileage/{mileageEntry}/remove', [MileageController::class, 'remove'])->name('mileage.remove.store');

    // Reports, for supervisors and administrators (A11). Each one is a page
    // with filters, and CSV downloads of the same numbers.
    Route::get('reports/mileage', [ReportController::class, 'mileage'])->name('reports.mileage');
    Route::get('reports/mileage/csv', [ReportController::class, 'mileageCsv'])->name('reports.mileage.csv');
    Route::get('reports/truck-checks', [ReportController::class, 'truckChecks'])->name('reports.truck-checks');
    Route::get('reports/truck-checks/csv', [ReportController::class, 'truckChecksCsv'])->name('reports.truck-checks.csv');

    // Admin → People, Units, and Checklist. The controllers check that the person is an administrator.
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::resource('users', UserController::class)->except(['show', 'destroy']);
        Route::post('users/{user}/deactivate', [UserController::class, 'deactivate'])->name('users.deactivate');
        Route::post('users/{user}/reactivate', [UserController::class, 'reactivate'])->name('users.reactivate');
        Route::post('users/{user}/reset-two-step', [UserController::class, 'resetTwoStep'])->name('users.reset-two-step');

        Route::resource('units', UnitController::class)->except(['show', 'destroy']);
        Route::post('units/{unit}/out-of-service', [UnitController::class, 'outOfService'])->name('units.out-of-service');
        Route::post('units/{unit}/return-to-service', [UnitController::class, 'returnToService'])->name('units.return-to-service');

        Route::get('checklist', [ChecklistController::class, 'edit'])->name('checklist.edit');
        Route::put('checklist', [ChecklistController::class, 'update'])->name('checklist.update');
    });
});
