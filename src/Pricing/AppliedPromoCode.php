<?php

declare(strict_types=1);

namespace App\Pricing;

final readonly class AppliedPromoCode
{
    public function __construct(
        public string $code,
        public int $percent,
        public int $discount,
        public ?int $minOrderTotal,
    ) {
    }
}
