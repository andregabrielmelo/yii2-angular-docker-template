<?php

declare(strict_types=1);

namespace app\core\auth;

use DateMalformedStringException;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;

/**
 * The current time (UTC). Token classes take a ClockInterface so tests can move time.
 */
final class SystemClock implements ClockInterface
{
    /**
     * @throws DateMalformedStringException
     */
    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone('UTC'));
    }
}
