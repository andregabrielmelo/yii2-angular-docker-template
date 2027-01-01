<?php

declare(strict_types=1);

namespace app\domain\users\enums;

use app\core\enums\Values;

/**
 * Every permission, named `<resource>:<action>`, the resource a Resource case. `bin/yii rbac/sync`
 * writes them to the RBAC tables; an ActiveController with `$resource = Resource::Users` checks
 * users:read and users:write.
 * The frontend's Permission enum mirrors this one.
 */
enum Permission: string
{
    use Values;

    case UsersRead = 'users:read';
    case UsersWrite = 'users:write';

    public function getDescription(): string
    {
        return match ($this) {
            self::UsersRead => 'See users',
            self::UsersWrite => 'Create, change and delete users',
        };
    }
}
