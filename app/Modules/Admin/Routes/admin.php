<?php

declare(strict_types=1);

use App\Modules\Admin\Http\Controllers\Admin\DashboardController;
use App\Modules\Admin\Http\Controllers\Admin\ManagerController;
use App\Modules\Admin\Http\Controllers\Admin\ProfileController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:admin', 'active.account'])->group(function (): void {
    Route::get('/', DashboardController::class)->name('dashboard');

    Route::get('profile', [ProfileController::class, 'show'])->name('profile');
    Route::put('profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    Route::get('admins', [ManagerController::class, 'index'])
        ->middleware('permission:admin.view')
        ->name('admins.index');

    Route::get('admins/create', [ManagerController::class, 'create'])
        ->middleware('permission:admin.create')
        ->name('admins.create');

    Route::post('admins', [ManagerController::class, 'store'])
        ->middleware('permission:admin.create')
        ->name('admins.store');

    Route::get('admins/{adminId}/edit', [ManagerController::class, 'edit'])
        ->middleware('permission:admin.update')
        ->name('admins.edit');

    Route::put('admins/{adminId}', [ManagerController::class, 'update'])
        ->middleware('permission:admin.update')
        ->name('admins.update');

    Route::post('admins/{adminId}/toggle-status', [ManagerController::class, 'toggleStatus'])
        ->middleware('permission:admin.update')
        ->name('admins.toggle-status');
});
