<?php

declare(strict_types=1);

use App\Modules\Setting\Http\Controllers\Admin\SettingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:admin', 'active.account'])->group(function (): void {
    Route::get('settings', [SettingController::class, 'index'])
        ->middleware('permission:setting.view')
        ->name('settings.index');

    Route::put('settings', [SettingController::class, 'update'])
        ->middleware('permission:setting.manage')
        ->name('settings.update');
});
