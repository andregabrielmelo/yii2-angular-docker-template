<?php

declare(strict_types=1);

namespace app\core\helpers;

use DateTime;
use DateTimeInterface;
use DateTimeZone;
use Exception;
use Yii;

/**
 * Dates between the database and the API: models format their date columns as ISO 8601 in
 * fields() (`2026-12-27T03:05:52+00:00`), and requests' ISO 8601 dates become column values.
 */
final class DateHelper
{
    /**
     * @throws Exception
     */
    public static function iso8601ToDatetime(string $iso8601): string
    {
        return new DateTime($iso8601, new DateTimeZone(Yii::$app->timeZone))->format('Y-m-d H:i:s');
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
