<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Support\Money;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function testPercentRoundsHalfUp(): void
    {
        self::assertSame(50, Money::percent(1000, 5));
        self::assertSame(17, Money::percent(333, 5));
        self::assertSame(70, Money::percent(999, 7));
        self::assertSame(1, Money::percent(50, 1));
        self::assertSame(0, Money::percent(100, 0));
        self::assertSame(0, Money::percent(0, 10));
    }

    public function testAllocateSplitsDeliveryWithoutLosingRubles(): void
    {
        $result = Money::allocate(490, ['llc' => 850, 'ip' => 316]);

        self::assertSame(['llc' => 357, 'ip' => 133], $result);
        self::assertSame(490, array_sum($result));
    }

    public function testAllocateGivesRemainderToTheLargestRemainder(): void
    {
        $result = Money::allocate(100, ['a' => 1, 'b' => 1, 'c' => 1]);

        self::assertSame(['a' => 34, 'b' => 33, 'c' => 33], $result);
        self::assertSame(100, array_sum($result));
    }

    public function testAllocateFallsBackToEqualSharesForZeroWeights(): void
    {
        $result = Money::allocate(100, ['a' => 0, 'b' => 0]);

        self::assertSame(['a' => 50, 'b' => 50], $result);
    }

    public function testAllocateReturnsZerosForZeroAmount(): void
    {
        self::assertSame(['a' => 0, 'b' => 0], Money::allocate(0, ['a' => 5, 'b' => 7]));
        self::assertSame([], Money::allocate(100, []));
    }

    public function testAllocateKeepsTotalForDifferentWeights(): void
    {
        $weights = ['llc' => 7350, 'ip' => 2640];

        foreach ([0, 1, 7, 490, 1290, 9999] as $amount) {
            self::assertSame($amount, array_sum(Money::allocate($amount, $weights)), 'Amount ' . $amount);
        }
    }
}
