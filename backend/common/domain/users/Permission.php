<?php

declare(strict_types=1);

namespace common\domain\users;

/**
 * Every permission, named `<resource>:<action>`. `./yii rbac/sync` writes them to the RBAC
 * tables; an ActiveController with `$resource = 'users'` checks users:read and users:write.
 * The frontend's Permission enum mirrors this one.
 */
enum Permission: string
{
    case UsersRead = 'users:read';
    case UsersWrite = 'users:write';

    public function description(): string
    {
        return match ($this) {
            self::UsersRead => 'See users',
            self::UsersWrite => 'Create, change and delete users',
        };
    }
}
