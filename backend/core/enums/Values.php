<?php

declare(strict_types=1);

namespace app\core\enums;

use BackedEnum;

/**
 * Lists a backed enum's values, for `in` validators and comparisons with stored values.
 *
 * @phpstan-require-implements BackedEnum
 */
trait Values
{
    /**
     * @return list<int|string>
     * @phpstan-return list<value-of<self>>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
