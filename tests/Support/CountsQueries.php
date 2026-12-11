<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;

/** Counts the SQL statements a callback runs (all connections, including those inside transactions). */
trait CountsQueries
{
    /**
     * @return array{count: int, statements: list<string>}
     */
    protected function captureQueries(callable $callback): array
    {
        $statements = [];
        DB::listen(function (QueryExecuted $query) use (&$statements): void {
            $statements[] = $query->sql;
        });

        $callback();

        return ['count' => count($statements), 'statements' => $statements];
    }

    protected function countQueries(callable $callback): int
    {
        return $this->captureQueries($callback)['count'];
    }
}
