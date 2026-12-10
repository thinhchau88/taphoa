<?php

declare(strict_types=1);

namespace App\Modules\Report\Reports;

use App\Modules\Report\DTOs\DateRange;
use Illuminate\Http\Request;

/** Validated filter values of a report request. Unknown or malformed values become null. */
final readonly class ReportFilters
{
    public function __construct(
        public DateRange $range,
        public ?string $channel = null,
        public ?string $method = null,
        public ?string $status = null,
        public ?string $type = null,
        public ?string $q = null,
        public ?int $threshold = null,
        public ?int $days = null,
        public bool $includeEmpty = false,
    ) {}

    public static function fromRequest(Request $request, DateRange $range): self
    {
        $code = static function (mixed $value): ?string {
            return is_string($value) && preg_match('/^[A-Z][A-Z_]{1,29}$/', $value) === 1 ? $value : null;
        };
        $int = static function (mixed $value, int $max): ?int {
            return is_string($value) && ctype_digit($value) && (int) $value <= $max ? (int) $value : null;
        };

        $q = $request->query('q');
        $q = is_string($q) ? trim($q) : '';

        $channel = $code($request->query('channel'));

        return new self(
            range: $range,
            channel: in_array($channel, ['ONLINE', 'POS'], true) ? $channel : null,
            method: $code($request->query('method')),
            status: $code($request->query('status')),
            type: $code($request->query('type')),
            q: $q !== '' ? mb_substr($q, 0, 100) : null,
            threshold: $int($request->query('threshold'), 1000000),
            days: $int($request->query('days'), 3650),
            includeEmpty: $request->query('include_empty') === '1',
        );
    }

    /** Drops filters the report does not support, so a crafted URL cannot change its meaning. */
    public function restrictedTo(ReportDefinition $definition): self
    {
        return new self(
            range: $this->range,
            channel: $definition->supports('channel') ? $this->channel : null,
            method: $definition->supports('method') ? $this->method : null,
            status: $definition->supports('status') ? $this->status : null,
            type: $definition->supports('type') ? $this->type : null,
            q: $definition->supports('q') ? $this->q : null,
            threshold: $definition->supports('threshold') ? $this->threshold : null,
            days: $definition->supports('days') ? $this->days : null,
            includeEmpty: $definition->supports('include_empty') && $this->includeEmpty,
        );
    }

    /**
     * @return array<string, string>
     */
    public function toQuery(): array
    {
        return array_filter([
            'from' => $this->range->from,
            'to' => $this->range->to,
            'channel' => $this->channel,
            'method' => $this->method,
            'status' => $this->status,
            'type' => $this->type,
            'q' => $this->q,
            'threshold' => $this->threshold !== null ? (string) $this->threshold : null,
            'days' => $this->days !== null ? (string) $this->days : null,
            'include_empty' => $this->includeEmpty ? '1' : null,
        ], fn (?string $v): bool => $v !== null);
    }
}
