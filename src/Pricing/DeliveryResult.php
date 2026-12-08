<?php

declare(strict_types=1);

namespace App\Pricing;

final readonly class DeliveryResult
{
    public function __construct(
        public DeliveryMethod $method,
        public int $basePrice,
        public int $price,
        public bool $isFree,
        public int $freeFrom,
    ) {
    }
}
