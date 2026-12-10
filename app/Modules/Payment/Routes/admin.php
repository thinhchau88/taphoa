<?php

declare(strict_types=1);

use App\Modules\Payment\Http\Controllers\Admin\BankTransactionController;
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

    // Bank transfers: history, manual entry and statement import need payment.record;
    // only payment.confirm_transfer turns a line into money.
    Route::get('bank-transactions', [BankTransactionController::class, 'index'])
        ->middleware('permission:payment.view')
        ->name('bank-transactions.index');

    Route::post('bank-transactions', [BankTransactionController::class, 'store'])
        ->middleware('permission:payment.record')
        ->name('bank-transactions.store');

    Route::post('bank-transactions/import', [BankTransactionController::class, 'import'])
        ->middleware('permission:payment.record')
        ->name('bank-transactions.import');

    Route::post('bank-transactions/{transactionId}/confirm', [BankTransactionController::class, 'confirm'])
        ->middleware('permission:payment.confirm_transfer')
        ->name('bank-transactions.confirm');

    Route::post('bank-transactions/{transactionId}/reject', [BankTransactionController::class, 'reject'])
        ->middleware('permission:payment.confirm_transfer')
        ->name('bank-transactions.reject');
});
