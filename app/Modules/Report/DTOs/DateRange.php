<?php

declare(strict_types=1);

namespace App\Modules\Report\DTOs;

use App\Shared\Support\BusinessTime;
use Carbon\CarbonImmutable;

/**
 * An inclusive range of shop calendar days (Asia/Ho_Chi_Minh).
 *
 * Business-date columns (orders.revenue_date, payments.business_date) are compared with
 * `from`/`to` directly; UTC timestamp columns use utcStart()/utcEnd() (end is exclusive).
 */
final readonly class DateRange
{
    public function __construct(
        public string $from,
        public string $to,
        private BusinessTime $time,
    ) {}

    public static function default(BusinessTime $time): self
    {
        $today = $time->businessDate();

        return new self(substr($today, 0, 8).'01', $today, $time);
    }

    /** Invalid or reversed input falls back to the current month. */
    public static function fromInput(?string $from, ?string $to, BusinessTime $time): self
    {
        $default = self::default($time);

        if (! self::isDate($from) || ! self::isDate($to) || $from > $to) {
            return $default;
        }

        return new self((string) $from, (string) $to, $time);
    }

    public function utcStart(): CarbonImmutable
    {
        return $this->time->utcRangeForDates($this->from, $this->to)[0];
    }

    /** Exclusive upper bound. */
    public function utcEnd(): CarbonImmutable
    {
        return $this->time->utcRangeForDates($this->from, $this->to)[1];
    }

    public function days(): int
    {
        return (int) CarbonImmutable::parse($this->from)->diffInDays(CarbonImmutable::parse($this->to)) + 1;
    }

    private static function isDate(?string $value): bool
    {
        if ($value === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }

        [$y, $m, $d] = array_map('intval', explode('-', $value));

        return checkdate($m, $d, $y);
    }
}
