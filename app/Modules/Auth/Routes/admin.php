<?php

declare(strict_types=1);

use App\Modules\Auth\Http\Controllers\Admin\ForgotPasswordController;
use App\Modules\Auth\Http\Controllers\Admin\LoginController;
use App\Modules\Auth\Http\Controllers\Admin\ResetPasswordController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest:admin')->group(function (): void {
    Route::get('login', [LoginController::class, 'show'])->name('login');
    Route::post('login', [LoginController::class, 'store'])
        ->middleware('throttle:20,1')
        ->name('login.store');

    Route::get('forgot-password', [ForgotPasswordController::class, 'show'])->name('password.request');
    Route::post('forgot-password', [ForgotPasswordController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('password.email');

    Route::get('reset-password/{token}', [ResetPasswordController::class, 'show'])->name('password.reset');
    Route::post('reset-password', [ResetPasswordController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('password.update');
});

Route::post('logout', [LoginController::class, 'destroy'])
    ->middleware('auth:admin')
    ->name('logout');
