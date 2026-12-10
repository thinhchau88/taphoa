<?php

declare(strict_types=1);

namespace App\Shared\Money;

use InvalidArgumentException;
use JsonSerializable;
use Stringable;

/**
 * An immutable amount of money in the shop currency.
 *
 * The amount is held as an integer number of minor units (for VND, whole
 * đồng), so no floating point arithmetic is ever involved. All rounding is
 * half-up (away from zero) and happens in this class only.
 */
final class Money implements JsonSerializable, Stringable
{
    private function __construct(private readonly int $amount) {}

    public static function of(int $amount): self
    {
        return new self($amount);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    /**
     * Build from a database DECIMAL value such as "125000.00".
     */
    public static function fromDecimal(string|int|null $value): self
    {
        if ($value === null || $value === '') {
            return self::zero();
        }

        $value = (string) $value;

        if (! preg_match('/^-?\d+(\.\d+)?$/', $value)) {
            throw new InvalidArgumentException("Invalid money value [{$value}].");
        }

        return new self((int) self::roundHalfUp(bcmul($value, self::factor(), 6)));
    }

    public function amount(): int
    {
        return $this->amount;
    }

    /**
     * Value for a DECIMAL(15,2) column, e.g. "125000.00".
     */
    public function toDecimal(): string
    {
        return bcdiv((string) $this->amount, self::factor(), 2);
    }

    public function add(self $other): self
    {
        return new self($this->amount + $other->amount);
    }

    public function subtract(self $other): self
    {
        return new self($this->amount - $other->amount);
    }

    public function multiply(int $quantity): self
    {
        return new self($this->amount * $quantity);
    }

    /**
     * A percentage of this amount, rounded half-up. $percent may be "7.5".
     */
    public function percentage(string|int $percent): self
    {
        $raw = bcdiv(bcmul((string) $this->amount, (string) $percent, 6), '100', 6);

        return new self((int) self::roundHalfUp($raw));
    }

    /**
     * This amount × numerator ÷ denominator, rounded half-up.
     * Used for proportional shares (e.g. the cost of 3 units out of 40).
     */
    public function ratio(int $numerator, int $denominator): self
    {
        if ($denominator === 0) {
            throw new InvalidArgumentException('Denominator cannot be zero.');
        }

        $raw = bcdiv(bcmul((string) $this->amount, (string) $numerator, 0), (string) $denominator, 6);

        return new self((int) self::roundHalfUp($raw));
    }

    /**
     * Split this amount in proportion to the given weights so that the parts
     * add up to exactly this amount (largest-remainder method).
     *
     * @param  array<array-key, int>  $weights  non-negative weights
     * @return array<array-key, self> same keys as $weights
     */
    public function allocate(array $weights): array
    {
        $total = array_sum($weights);

        if ($weights === [] || $total <= 0) {
            throw new InvalidArgumentException('Weights must contain at least one positive value.');
        }

        $shares = [];
        $remainders = [];
        $allocated = 0;

        foreach ($weights as $key => $weight) {
            if ($weight < 0) {
                throw new InvalidArgumentException('Weights cannot be negative.');
            }

            $exact = bcdiv(bcmul((string) $this->amount, (string) $weight, 0), (string) $total, 6);
            $floor = (int) bcadd($exact, '0', 0); // truncates toward zero
            $shares[$key] = $floor;
            $remainders[$key] = bcsub($exact, (string) $floor, 6);
            $allocated += $floor;
        }

        $left = $this->amount - $allocated;
        $step = $left <=> 0;

        // Hand out the leftover units to the largest fractional parts first.
        uasort($remainders, fn (string $a, string $b): int => bccomp(ltrim($b, '-'), ltrim($a, '-'), 6));

        foreach (array_keys($remainders) as $key) {
            if ($left === 0) {
                break;
            }
            $shares[$key] += $step;
            $left -= $step;
        }

        return array_map(fn (int $share): self => new self($share), $shares);
    }

    public function isZero(): bool
    {
        return $this->amount === 0;
    }

    public function isNegative(): bool
    {
        return $this->amount < 0;
    }

    public function isPositive(): bool
    {
        return $this->amount > 0;
    }

    public function equals(self $other): bool
    {
        return $this->amount === $other->amount;
    }

    public function compareTo(self $other): int
    {
        return $this->amount <=> $other->amount;
    }

    public function greaterThan(self $other): bool
    {
        return $this->amount > $other->amount;
    }

    public function lessThan(self $other): bool
    {
        return $this->amount < $other->amount;
    }

    /**
     * Human-readable amount, e.g. "1.234.567 ₫".
     */
    public function format(bool $withSymbol = true): string
    {
        /** @var array{symbol: string, precision: int, thousands_separator: string, decimal_separator: string, symbol_after_amount: bool} $currency */
        $currency = config('shop.currency');

        $number = number_format(
            (float) bcdiv((string) abs($this->amount), self::factor(), $currency['precision']),
            $currency['precision'],
            $currency['decimal_separator'],
            $currency['thousands_separator'],
        );

        if ($this->amount < 0) {
            $number = '-'.$number;
        }

        if (! $withSymbol) {
            return $number;
        }

        return $currency['symbol_after_amount']
            ? $number.' '.$currency['symbol']
            : $currency['symbol'].$number;
    }

    public function jsonSerialize(): int
    {
        return $this->amount;
    }

    public function __toString(): string
    {
        return $this->format();
    }

    /**
     * Minor units per major unit as a string (VND: "1").
     */
    private static function factor(): string
    {
        return bcpow('10', (string) config('shop.currency.precision', 0));
    }

    private static function roundHalfUp(string $value): string
    {
        $adjustment = str_starts_with($value, '-') ? '-0.5' : '0.5';

        return bcadd($value, $adjustment, 0);
    }
}
