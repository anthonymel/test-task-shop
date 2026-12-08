<?php

declare(strict_types=1);

namespace App\Catalog;

use DateTimeImmutable;
use DateTimeZone;

final readonly class PromoCode
{
    public function __construct(
        public string $code,
        public int $percent,
        public string $startsOn,
        public string $endsOn,
        public ?int $minOrderTotal,
    ) {
    }

    public function isActiveOn(DateTimeImmutable $moment, DateTimeZone $timezone): bool
    {
        $date = $moment->setTimezone($timezone)->format('Y-m-d');

        return $this->startsOn <= $date && $date <= $this->endsOn;
    }
}
