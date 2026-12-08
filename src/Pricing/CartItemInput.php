<?php

declare(strict_types=1);

namespace App\Pricing;

final readonly class CartItemInput
{
    public const MAX_QUANTITY = 999;

    public function __construct(
        public string $productId,
        public int $quantity,
    ) {
    }
}
