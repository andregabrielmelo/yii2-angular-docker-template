<?php

declare(strict_types=1);

namespace app\domain\users;

use LogicException;
use yii\di\Instance;
use yii\rbac\DbManager;

use function in_array;

/**
 * Roles and permissions in the RBAC tables (yii\rbac\DbManager), kept in step with the Role
 * and Permission enums.
 */
final class Rbac
{
    public static function manager(): DbManager
    {
        return Instance::ensure('authManager', DbManager::class);
    }

    /**
     * Gives a user exactly this role.
     */
    public static function assignRole(int $userId, Role $role): void
    {
        $manager = self::manager();
        $roles = $manager->getRolesByUser($userId);
        if (array_keys($roles) === [$role->value]) {
            return;
        }
        foreach ($roles as $current) {
            $manager->revoke($current, $userId);
        }
        $item = $manager->getRole($role->value) ?? throw new LogicException("Role {$role->value} doesn't exist: run ./yii rbac/sync.");
        $manager->assign($item, $userId);
    }

    /**
     * Writes the enums to the RBAC tables: adds and updates roles and permissions, sets each
     * role's permissions, and removes the ones the enums no longer have. Returns what changed.
     *
     * @return list<string>
     */
    public static function sync(): array
    {
        $manager = self::manager();
        $changes = [];

        foreach (Permission::cases() as $permission) {
            $changes = [...$changes, ...self::upsert($manager, $permission)];
        }
        foreach (Role::cases() as $role) {
            $changes = [...$changes, ...self::upsert($manager, $role)];
            $item = $manager->getRole($role->value);
            if ($item === null) {
                continue;
            }
            $wanted = array_map(static fn(Permission $p): string => $p->value, $role->permissions());
            $current = array_keys($manager->getChildren($role->value));
            foreach (array_diff($current, $wanted) as $name) {
                $child = $manager->getPermission((string) $name) ?? $manager->getRole((string) $name);
                if ($child !== null) {
                    $manager->removeChild($item, $child);
                    $changes[] = "{$role->value}: removed {$name}";
                }
            }
            foreach (array_diff($wanted, $current) as $name) {
                $child = $manager->getPermission($name);
                if ($child !== null) {
                    $manager->addChild($item, $child);
                    $changes[] = "{$role->value}: added {$name}";
                }
            }
        }

        $roles = Role::values();
        foreach ($manager->getRoles() as $name => $item) {
            if (!in_array($name, $roles, true)) {
                $manager->remove($item);
                $changes[] = "removed role {$name}";
            }
        }
        $permissions = array_column(Permission::cases(), 'value');
        foreach ($manager->getPermissions() as $name => $item) {
            if (!in_array($name, $permissions, true)) {
                $manager->remove($item);
                $changes[] = "removed permission {$name}";
            }
        }

        return $changes;
    }

    /**
     * @return list<string>
     */
    private static function upsert(DbManager $manager, Permission|Role $definition): array
    {
        $isRole = $definition instanceof Role;
        $item = $isRole ? $manager->createRole($definition->value) : $manager->createPermission($definition->value);
        $item->description = $definition->description();
        $existing = $isRole ? $manager->getRole($item->name) : $manager->getPermission($item->name);
        if ($existing === null) {
            $manager->add($item);

            return ["added {$item->name}"];
        }
        if ($existing->description !== $item->description) {
            $manager->update($item->name, $item);

            return ["updated {$item->name}"];
        }

        return [];
    }
}
