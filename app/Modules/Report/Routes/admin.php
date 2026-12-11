<?php

declare(strict_types=1);

use App\Modules\Report\Http\Controllers\Admin\ReportController;
use Illuminate\Support\Facades\Route;

// The hub and each report authorise per report inside the controller (financial reports need
// report.financial, inventory reports need inventory.view); exports additionally need report.export.
Route::middleware(['auth:admin', 'active.account'])->group(function (): void {
    Route::get('reports', [ReportController::class, 'index'])->name('reports.index');

    Route::get('reports/{key}/export', [ReportController::class, 'export'])
        ->middleware(['permission:report.export', 'throttle:10,1'])
        ->where('key', '[a-z][a-z-]*')
        ->name('reports.export');

    Route::get('reports/{key}', [ReportController::class, 'show'])
        ->where('key', '[a-z][a-z-]*')
        ->name('reports.show');
});
