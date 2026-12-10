<?php

declare(strict_types=1);

namespace App\Modules\Report\Services;

use App\Modules\Report\Reports\ReportDefinition;
use App\Modules\Report\Reports\ReportFilters;
use App\Shared\Money\Money;
use App\Shared\Support\BusinessTime;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

/** Runs a report definition: paginated rows, totals, and cell formatting for screen and CSV. */
final class ReportRunner
{
    public const PER_PAGE = 50;

    public function __construct(private readonly BusinessTime $time) {}

    /**
     * @return LengthAwarePaginator<int, object>
     */
    public function page(ReportDefinition $definition, ReportFilters $filters): LengthAwarePaginator
    {
        /** @var LengthAwarePaginator<int, object> $page */
        $page = ($definition->query)($filters)->paginate(self::PER_PAGE);

        return $page->withQueryString();
    }

    /**
     * Totals over the whole result set (not just the current page), computed in SQL.
     *
     * @return array<string, string>
     */
    public function totals(ReportDefinition $definition, ReportFilters $filters): array
    {
        $totals = [];

        if ($definition->sum !== []) {
            $expressions = array_map(fn (string $c): string => "COALESCE(SUM(t.{$c}), 0) AS {$c}", $definition->sum);
            $row = DB::query()
                ->fromSub(($definition->query)($filters)->reorder(), 't')
                ->selectRaw(implode(', ', $expressions))
                ->first();

            foreach ($definition->sum as $column) {
                $totals[$column] = (string) ($row->{$column} ?? '0');
            }

            foreach ($definition->percentOf as $column => [$part, $whole]) {
                $totals[$column] = ReportSql::percent($totals[$part] ?? '0', $totals[$whole] ?? '0');
            }
        }

        return $totals;
    }

    /**
     * @return array<string, string>
     */
    public function extra(ReportDefinition $definition, ReportFilters $filters): array
    {
        return $definition->extra === null ? [] : ($definition->extra)($filters);
    }

    /** Value as shown on screen. */
    public function display(mixed $value, string $type, bool $masked = false): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if ($masked) {
            return $this->mask((string) $value);
        }

        return match ($type) {
            'money' => Money::fromDecimal($this->numeric($value))->format(),
            'int' => number_format((int) $value, 0, ',', '.'),
            'percent' => number_format((float) $value, 2, ',', '.').'%',
            'date' => $this->time->formatDate((string) $value, 'd/m/Y'),
            'datetime' => $this->time->formatDateTime((string) $value),
            default => (string) $value,
        };
    }

    /** Value as written to CSV: machine-readable, formula-safe. */
    public function csv(mixed $value, string $type, bool $masked = false): string
    {
        if ($value === null || $value === '') {
            return '';
        }

        if ($masked) {
            return $this->mask((string) $value);
        }

        return match ($type) {
            'money' => $this->plainDecimal($this->numeric($value)),
            'int' => (string) (int) $value,
            'percent' => $this->plainDecimal($this->numeric($value)),
            'date' => substr((string) $value, 0, 10),
            'datetime' => $this->time->formatDateTime((string) $value, 'Y-m-d H:i:s'),
            default => $this->neutraliseFormula((string) $value),
        };
    }

    /**
     * Cells starting with = + - @ tab or CR are executed as formulas by spreadsheet software;
     * a leading apostrophe makes them plain text.
     */
    public function neutraliseFormula(string $value): string
    {
        return $value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'".$value : $value;
    }

    /** Keeps the last three characters of a contact value. */
    public function mask(string $value): string
    {
        $length = mb_strlen($value);

        return $length <= 3 ? str_repeat('*', $length) : str_repeat('*', $length - 3).mb_substr($value, -3);
    }

    private function numeric(mixed $value): string
    {
        $text = (string) $value;

        return preg_match('/^-?\d+(\.\d+)?$/', $text) === 1 ? $text : '0';
    }

    private function plainDecimal(string $value): string
    {
        return str_contains($value, '.') ? rtrim(rtrim($value, '0'), '.') : $value;
    }
}
