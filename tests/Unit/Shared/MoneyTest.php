<?php

namespace Tests\Unit\Shared;

use App\Shared\Money\Money;
use InvalidArgumentException;
use Tests\TestCase;

class MoneyTest extends TestCase
{
    public function test_it_converts_to_and_from_database_decimals(): void
    {
        $this->assertSame(125000, Money::fromDecimal('125000.00')->amount());
        $this->assertSame('125000.00', Money::of(125000)->toDecimal());
        $this->assertSame(0, Money::fromDecimal(null)->amount());
    }

    public function test_it_rounds_half_up_when_a_decimal_has_fractions_of_a_dong(): void
    {
        $this->assertSame(20833, Money::fromDecimal('20833.3333')->amount());
        $this->assertSame(20834, Money::fromDecimal('20833.5')->amount());
        $this->assertSame(-20834, Money::fromDecimal('-20833.5')->amount());
    }

    public function test_it_rejects_malformed_values(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Money::fromDecimal('12,000');
    }

    public function test_arithmetic_returns_new_instances(): void
    {
        $price = Money::of(25000);
        $total = $price->multiply(5)->add(Money::of(1000))->subtract(Money::of(500));

        $this->assertSame(125500, $total->amount());
        $this->assertSame(25000, $price->amount());
    }

    public function test_percentage_is_rounded_half_up(): void
    {
        $this->assertSame(7500, Money::of(100000)->percentage('7.5')->amount());
        $this->assertSame(3334, Money::of(33335)->percentage(10)->amount()); // 3333.5 -> 3334
    }

    public function test_ratio_gives_a_proportional_share(): void
    {
        // Cost of 3 cans out of 40 costing 800,000 in total.
        $this->assertSame(60000, Money::of(800000)->ratio(3, 40)->amount());
        // One carton out of three costing 1,410,000.
        $this->assertSame(470000, Money::of(1410000)->ratio(1, 3)->amount());
    }

    public function test_allocate_splits_without_losing_a_dong(): void
    {
        // A 100,000 order discount over lines worth 1,120,000 and 125,000.
        $parts = Money::of(100000)->allocate(['carton' => 1120000, 'can' => 125000]);

        $this->assertSame(100000, $parts['carton']->amount() + $parts['can']->amount());
        $this->assertSame(89960, $parts['carton']->amount());
        $this->assertSame(10040, $parts['can']->amount());
    }

    public function test_allocate_distributes_remainders_to_the_largest_fractions(): void
    {
        $parts = Money::of(100)->allocate([1, 1, 1]);

        $this->assertSame(100, array_sum(array_map(fn (Money $m): int => $m->amount(), $parts)));
        $this->assertSame([34, 33, 33], array_map(fn (Money $m): int => $m->amount(), $parts));
    }

    public function test_it_formats_vietnamese_dong(): void
    {
        $this->assertSame('1.234.567 ₫', Money::of(1234567)->format());
        $this->assertSame('1.234.567', Money::of(1234567)->format(withSymbol: false));
        $this->assertSame('-5.000 ₫', Money::of(-5000)->format());
        $this->assertSame('0 ₫', (string) Money::zero());
    }

    public function test_comparisons(): void
    {
        $this->assertTrue(Money::of(10)->greaterThan(Money::of(9)));
        $this->assertTrue(Money::of(9)->lessThan(Money::of(10)));
        $this->assertTrue(Money::of(10)->equals(Money::of(10)));
        $this->assertTrue(Money::zero()->isZero());
        $this->assertTrue(Money::of(-1)->isNegative());
    }
}
