<?php

declare(strict_types=1);

namespace App\Shared\Support;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * The single place that knows about the two time zones of the system.
 *
 * - Storage and computation: UTC (config('app.timezone')).
 * - Display and "which business day is this": the shop's time zone
 *   (config('shop.display_timezone'), Asia/Ho_Chi_Minh by default).
 *
 * Business dates (revenue date, payment business date...) are stored as DATE
 * values computed here, so reports never convert time zones in SQL.
 */
final class BusinessTime
{
    public function __construct(private readonly string $displayTimezone) {}

    public function displayTimezone(): string
    {
        return $this->displayTimezone;
    }

    /** Current moment in UTC. */
    public function now(): CarbonImmutable
    {
        return CarbonImmutable::now('UTC');
    }

    /** The same instant expressed in the shop's time zone. */
    public function toDisplay(DateTimeInterface|string $moment): CarbonImmutable
    {
        return $this->parseUtc($moment)->setTimezone($this->displayTimezone);
    }

    /** Parse a date/time entered in the shop's display time zone into UTC. */
    public function fromDisplay(string $moment): CarbonImmutable
    {
        return CarbonImmutable::parse($moment, $this->displayTimezone)->utc();
    }

    /** The shop's calendar day (Y-m-d) that an instant falls on. */
    public function businessDate(DateTimeInterface|string|null $moment = null): string
    {
        return $this->toDisplay($moment ?? $this->now())->toDateString();
    }

    /**
     * The UTC range [start, end) covering one or more shop calendar days.
     * Use it to filter UTC timestamp columns by local dates.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function utcRangeForDates(string $fromDate, ?string $toDate = null): array
    {
        $start = CarbonImmutable::parse($fromDate, $this->displayTimezone)->startOfDay();
        $end = CarbonImmutable::parse($toDate ?? $fromDate, $this->displayTimezone)->startOfDay()->addDay();

        return [$start->utc(), $end->utc()];
    }

    public function formatDateTime(DateTimeInterface|string|null $moment, ?string $format = null): string
    {
        if ($moment === null || $moment === '') {
            return '';
        }

        return $this->toDisplay($moment)->format($format ?? (string) config('shop.datetime_format'));
    }

    public function formatDate(DateTimeInterface|string|null $moment, ?string $format = null): string
    {
        if ($moment === null || $moment === '') {
            return '';
        }

        return $this->toDisplay($moment)->format($format ?? (string) config('shop.date_format'));
    }

    private function parseUtc(DateTimeInterface|string $moment): CarbonImmutable
    {
        return $moment instanceof DateTimeInterface
            ? CarbonImmutable::instance($moment)
            : CarbonImmutable::parse($moment, 'UTC');
    }
}
