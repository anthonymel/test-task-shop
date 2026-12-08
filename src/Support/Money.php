<?php

declare(strict_types=1);

namespace App\Support;

/**
 * All prices are whole rubles, so every percentage is rounded to a whole ruble.
 * Rounding is "half up" (0.5 -> 1), which is the least surprising rule for a customer.
 */
final class Money
{
    private function __construct()
    {
    }

    /**
     * Returns `$percent` of `$amount`, rounded half up to a whole ruble.
     */
    public static function percent(int $amount, int $percent): int
    {
        if ($amount <= 0 || $percent <= 0) {
            return 0;
        }

        return intdiv($amount * $percent + 50, 100);
    }

    /**
     * Splits `$amount` proportionally to `$weights` using the largest remainder method.
     * The sum of the result always equals `$amount` (for non-negative input).
     *
     * @param array<string, int> $weights
     * @return array<string, int>
     */
    public static function allocate(int $amount, array $weights): array
    {
        $result = array_fill_keys(array_keys($weights), 0);

        if ($weights === [] || $amount === 0) {
            return $result;
        }

        if (array_sum($weights) === 0) {
            $weights = array_map(static fn (): int => 1, $weights);
        }

        $totalWeight = array_sum($weights);
        $remainders = [];
        $allocated = 0;

        foreach ($weights as $key => $weight) {
            $numerator = $amount * $weight;
            $share = intdiv($numerator, $totalWeight);
            $result[$key] = $share;
            $allocated += $share;
            $remainders[$key] = $numerator % $totalWeight;
        }

        $remainder = $amount - $allocated;

        if ($remainder > 0) {
            // arsort is stable in PHP 8, so equal remainders keep the catalog order.
            arsort($remainders);

            foreach (array_keys($remainders) as $key) {
                if ($remainder === 0) {
                    break;
                }

                $result[$key]++;
                $remainder--;
            }
        }

        return $result;
    }
}
