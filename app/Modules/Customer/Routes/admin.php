<?php

declare(strict_types=1);

use App\Modules\Customer\Http\Controllers\Admin\CustomerController;
use App\Modules\Customer\Http\Controllers\Admin\CustomerGroupController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:admin', 'active.account'])->group(function (): void {
    Route::get('customer-groups', [CustomerGroupController::class, 'index'])
        ->middleware('permission:customer.view')
        ->name('customer-groups.index');

    Route::post('customer-groups', [CustomerGroupController::class, 'store'])
        ->middleware('permission:customers.manage')
        ->name('customer-groups.store');

    Route::put('customer-groups/{groupId}', [CustomerGroupController::class, 'update'])
        ->middleware('permission:customers.manage')
        ->name('customer-groups.update');
    Route::get('customers', [CustomerController::class, 'index'])
        ->middleware('permission:customer.view')
        ->name('customers.index');

    Route::get('customers/{customerId}', [CustomerController::class, 'show'])
        ->middleware('permission:customer.view')
        ->name('customers.show');

    Route::post('customers/{customerId}/group', [CustomerController::class, 'changeGroup'])
        ->middleware('permission:customer.change_group')
        ->name('customers.change-group');

    Route::post('customers/{customerId}/toggle-status', [CustomerController::class, 'toggleStatus'])
        ->middleware('permission:customer.update')
        ->name('customers.toggle-status');
});
