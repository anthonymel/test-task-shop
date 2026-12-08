<?php

declare(strict_types=1);

namespace App\Pricing;

use App\Catalog\PromotionApplication;

final readonly class CalculatedItem
{
    public function __construct(
        public string $productId,
        public string $sku,
        public string $name,
        public int $quantity,
        public int $unitPrice,
        public int $baseTotal,
        public int $discountPercent,
        public int $loyaltyPercent,
        public int $promotionPercent,
        public int $discountTotal,
        public int $total,
        public string $legalEntityId,
        public bool $isGift,
        public ?PromotionApplication $promotion,
    ) {
    }
}
