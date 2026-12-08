<?php

declare(strict_types=1);

namespace App\Pricing;

final readonly class Payment
{
    public function __construct(
        public string $legalEntityId,
        public string $legalEntityName,
        public int $amount,
    ) {
    }
}
