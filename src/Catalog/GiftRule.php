<?php

declare(strict_types=1);

namespace App\Catalog;

final readonly class GiftRule
{
    public function __construct(
        public string $productId,
        public string $sku,
        public string $name,
        public int $threshold,
        public string $legalEntityId,
    ) {
    }
}
