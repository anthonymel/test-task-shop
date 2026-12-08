<?php

declare(strict_types=1);

namespace App\Pricing;

final readonly class GiftResult
{
    public function __construct(
        public string $productId,
        public string $sku,
        public string $name,
        public int $quantity,
        public int $threshold,
    ) {
    }
}
