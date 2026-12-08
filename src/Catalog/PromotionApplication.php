<?php

declare(strict_types=1);

namespace App\Catalog;

/**
 * The winning (highest-percent) active category promotion for a product.
 * Category promotions do not stack, so exactly one promotion is applied per line.
 */
final readonly class PromotionApplication
{
    public function __construct(
        public string $categoryId,
        public string $categoryName,
        public int $percent,
        public string $startsOn,
        public string $endsOn,
    ) {
    }
}
