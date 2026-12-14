<?php

declare(strict_types=1);

namespace tests\Support;

use DateInterval;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * A clock that only moves when told to.
 */
final class FrozenClock implements ClockInterface
{
    public function __construct(
        private DateTimeImmutable $now = new DateTimeImmutable(),
    ) {}

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    /** Moves the clock; a negative number moves it back. */
    public function advance(int $seconds): void
    {
        $interval = new DateInterval('PT' . abs($seconds) . 'S');
        $this->now = $seconds < 0 ? $this->now->sub($interval) : $this->now->add($interval);
    }
}
