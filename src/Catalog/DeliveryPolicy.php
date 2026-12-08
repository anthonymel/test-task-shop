<?php

declare(strict_types=1);

namespace App\Catalog;

final readonly class DeliveryPolicy
{
    public function __construct(
        public int $standardCost,
        public int $expressCost,
        public int $freeFrom,
    ) {
    }
}
