<?php

declare(strict_types=1);

namespace App\Catalog;

use DateTimeImmutable;
use DateTimeZone;

final readonly class Promotion
{
    public function __construct(
        public int $percent,
        public string $startsOn,
        public string $endsOn,
    ) {
    }

    /**
     * Promotion dates are inclusive and are always interpreted in the store timezone
     * (Europe/Moscow), regardless of the timezone of the incoming moment.
     */
    public function isActiveOn(DateTimeImmutable $moment, DateTimeZone $timezone): bool
    {
        $date = $moment->setTimezone($timezone)->format('Y-m-d');

        return $this->startsOn <= $date && $date <= $this->endsOn;
    }
}
