<?php

declare(strict_types=1);

namespace App\Modules\Report\Reports;

use Closure;
use Illuminate\Database\Query\Builder;

/**
 * One report: its permission, columns and the SQL that produces its rows.
 *
 * Column types: text, int, money, percent, date, datetime.
 * A column marked `sensitive` holds customer contact data and is masked for viewers
 * without `customer.view` (on screen and in exports).
 */
final readonly class ReportDefinition
{
    /**
     * @param  list<array{key: string, label: string, type: string, sensitive?: bool}>  $columns
     * @param  Closure(ReportFilters): Builder  $query
     * @param  list<string>  $filters  supported filters: range, channel, method, status, type, q, threshold, days, include_empty
     * @param  list<string>  $sum  numeric columns to total in the summary
     * @param  array<string, array{0: string, 1: string}>  $percentOf  percent column => [part column, whole column]
     * @param  (Closure(ReportFilters): array<string, string>)|null  $extra  extra money summary lines (label => amount)
     */
    public function __construct(
        public string $key,
        public string $title,
        public string $description,
        public string $group,
        public string $permission,
        public array $columns,
        public Closure $query,
        public array $filters = ['range'],
        public array $sum = [],
        public array $percentOf = [],
        public ?Closure $extra = null,
        public ?string $note = null,
    ) {}

    public function supports(string $filter): bool
    {
        return in_array($filter, $this->filters, true);
    }
}
