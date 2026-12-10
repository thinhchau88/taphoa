<?php

declare(strict_types=1);

use App\Modules\Role\Http\Controllers\Admin\RoleController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:admin', 'active.account'])->group(function (): void {
    Route::get('roles', [RoleController::class, 'index'])
        ->middleware('permission:role.view')
        ->name('roles.index');

    Route::get('roles/create', [RoleController::class, 'create'])
        ->middleware('permission:role.manage')
        ->name('roles.create');

    Route::post('roles', [RoleController::class, 'store'])
        ->middleware('permission:role.manage')
        ->name('roles.store');

    Route::get('roles/{roleId}/edit', [RoleController::class, 'edit'])
        ->middleware('permission:role.manage')
        ->name('roles.edit');

    Route::put('roles/{roleId}', [RoleController::class, 'update'])
        ->middleware('permission:role.manage')
        ->name('roles.update');

    Route::delete('roles/{roleId}', [RoleController::class, 'destroy'])
        ->middleware('permission:role.manage')
        ->name('roles.destroy');
});
