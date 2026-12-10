<?php

declare(strict_types=1);

use App\Modules\Credit\Http\Controllers\Admin\CreditController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:admin', 'active.account'])->group(function (): void {
    Route::get('credit', [CreditController::class, 'index'])
        ->middleware('permission:credit.view')
        ->name('credit.index');

    Route::get('credit/{customerId}', [CreditController::class, 'show'])
        ->middleware('permission:credit.view')
        ->name('credit.show');

    Route::post('credit/{customerId}/toggle-enabled', [CreditController::class, 'toggleEnabled'])
        ->middleware('permission:credit.enable_customer')
        ->name('credit.toggle');

    Route::post('credit/{customerId}/repayment', [CreditController::class, 'recordRepayment'])
        ->middleware('permission:credit.record_payment')
        ->name('credit.repayment');

    Route::post('credit/{customerId}/adjust', [CreditController::class, 'adjust'])
        ->middleware('permission:credit.adjust')
        ->name('credit.adjust');

    Route::post('credit/{customerId}/transactions/{transactionId}/reverse', [CreditController::class, 'reverse'])
        ->middleware('permission:credit.reverse')
        ->name('credit.reverse');
});
