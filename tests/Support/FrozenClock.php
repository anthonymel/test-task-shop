<?php

declare(strict_types=1);

namespace App\Tests\Support;

use App\Support\Clock;
use DateTimeImmutable;

final class FrozenClock implements Clock
{
    public function __construct(private readonly DateTimeImmutable $now)
    {
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }
}
