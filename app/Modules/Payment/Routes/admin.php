<?php

declare(strict_types=1);

use App\Modules\Payment\Http\Controllers\Admin\PaymentController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:admin', 'active.account'])->group(function (): void {
    Route::get('payments', [PaymentController::class, 'index'])
        ->middleware('permission:payment.view')
        ->name('payments.index');

    Route::post('orders/{orderId}/payments', [PaymentController::class, 'recordOrderPayment'])
        ->middleware('permission:payment.record')
        ->name('orders.payments.record');

    Route::post('refunds/{refundId}/payout', [PaymentController::class, 'payoutRefund'])
        ->middleware('permission:payment.refund')
        ->name('refunds.payout');
});
