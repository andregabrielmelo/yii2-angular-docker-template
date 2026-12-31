<?php

declare(strict_types=1);

namespace app\domain\users\enums;

use app\core\enums\Values;

/**
 * Every resource whose access is checked: the `<resource>` part of each Permission. An
 * ActiveController with `$resource = Resource::Users` checks users:read and users:write, so a
 * new resource gets a case here and its two Permission cases.
 */
enum Resource: string
{
    use Values;

    case Users = 'users';
}
