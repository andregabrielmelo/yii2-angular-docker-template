<?php

declare(strict_types=1);

namespace app\core\helpers;

use DateTime;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Exception;
use Yii;

/**
 * Dates between the database and the API: models format their date columns as ISO 8601 in
 * fields() (`2026-12-27T03:05:52+00:00`).
 */
final class DateHelper
{
    /**
     * The current time as timestamptz columns take it, with microseconds and the offset.
     */
    public static function now(): string
    {
        return new DateTimeImmutable()->format('Y-m-d H:i:s.uP');
    }

    /**
     * @throws Exception
     */
    public static function datetimeToIso8601(?string $dateStr): ?string
    {
        if ($dateStr === null || $dateStr === '') {
            return null;
        }

        return new DateTime($dateStr, new DateTimeZone(Yii::$app->timeZone))->format(DateTimeInterface::ATOM);
    }
}
