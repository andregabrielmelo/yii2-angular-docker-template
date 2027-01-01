<?php

declare(strict_types=1);

namespace app\domain\users\enums;

use app\core\enums\Values;

/**
 * The roles, each a set of permissions. A user has one or more roles, and the permissions of
 * all of them. Changing this enum and running `bin/yii rbac/sync` updates the RBAC tables.
 */
enum Role: string
{
    use Values;

    case Admin = 'admin';
    case User = 'user';

    /**
     * @return list<Permission>
     */
    public function getPermissions(): array
    {
        return match ($this) {
            self::Admin => Permission::cases(),
            self::User => [],
        };
    }

    public function getDescription(): string
    {
        return match ($this) {
            self::Admin => 'Administrator: every permission',
            self::User => 'User: their own account only',
        };
    }
}
