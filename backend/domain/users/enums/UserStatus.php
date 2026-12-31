<?php

declare(strict_types=1);

namespace app\domain\users\enums;

use app\core\enums\Values;

enum UserStatus: string
{
    use Values;

    /** Registered, email not confirmed yet: can't sign in. */
    case Inactive = 'inactive';
    case Active = 'active';
    /** Turned off by an admin: can't sign in, and every session ends. */
    case Disabled = 'disabled';
}
