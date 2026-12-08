<?php

declare(strict_types=1);

namespace App\Pricing;

use RuntimeException;

final class PricingException extends RuntimeException
{
    /**
     * @param list<array{field?: string, message: string}> $details
     */
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }
}
