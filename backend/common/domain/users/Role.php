<?php

declare(strict_types=1);

namespace common\domain\users;

/**
 * The roles, each a set of permissions. A user has exactly one role. Changing this enum and
 * running `./yii rbac/sync` updates the RBAC tables.
 */
enum Role: string
{
    case Admin = 'admin';
    case User = 'user';

    /**
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Admin => Permission::cases(),
            self::User => [],
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Admin => 'Administrator: every permission',
            self::User => 'User: their own account only',
        };
    }

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
