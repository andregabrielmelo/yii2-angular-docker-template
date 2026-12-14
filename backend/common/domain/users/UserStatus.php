<?php

declare(strict_types=1);

namespace common\domain\users;

enum UserStatus: string
{
    /** Registered, email not confirmed yet: can't sign in. */
    case Inactive = 'inactive';
    case Active = 'active';
    /** Turned off by an admin: can't sign in, and every session ends. */
    case Disabled = 'disabled';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
