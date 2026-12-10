<?php

use App\Modules\Payment\Http\Controllers\Webhook\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/payments/{gateway}/ipn', [PaymentWebhookController::class, 'handle'])
    ->name('payments.ipn');
