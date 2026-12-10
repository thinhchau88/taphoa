<?php

declare(strict_types=1);

namespace App\Shared\Http\Controllers;

use App\Shared\Support\BusinessTime;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * GET /health — application and database status for monitoring.
 * Deliberately reveals no versions, paths or credentials.
 */
final class HealthController
{
    public function __invoke(BusinessTime $time): JsonResponse
    {
        $database = 'ok';

        try {
            DB::select('select 1');
        } catch (Throwable $e) {
            report($e);
            $database = 'unavailable';
        }

        $healthy = $database === 'ok';

        return new JsonResponse([
            'status' => $healthy ? 'ok' : 'degraded',
            'checks' => ['app' => 'ok', 'database' => $database],
            'time_utc' => $time->now()->toIso8601String(),
        ], $healthy ? 200 : 503);
    }
}
