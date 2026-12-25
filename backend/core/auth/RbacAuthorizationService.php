<?php

declare(strict_types=1);

namespace app\core\auth;

use app\domain\users\Permission;
use app\domain\users\Role;
use LogicException;
use yii\rbac\ManagerInterface;

/**
 * AuthorizationServiceInterface over Yii's RBAC manager (the authManager component, a
 * DbManager): roles are assigned in auth_assignment, and permissions come from the roles.
 */
final readonly class RbacAuthorizationService implements AuthorizationServiceInterface
{
    public function __construct(private ManagerInterface $authManager) {}

    public function assignRole(int $userId, Role $role): void
    {
        $roles = $this->authManager->getRolesByUser($userId);
        if (array_keys($roles) === [$role->value]) {
            return;
        }
        foreach ($roles as $current) {
            $this->authManager->revoke($current, $userId);
        }
        $item = $this->authManager->getRole($role->value) ?? throw new LogicException("Role $role->value doesn't exist: run ./yii rbac/sync.");
        $this->authManager->assign($item, $userId);
    }

    public function roleOf(int $userId): ?Role
    {
        foreach (array_keys($this->authManager->getRolesByUser($userId)) as $name) {
            $role = Role::tryFrom((string) $name);
            if ($role !== null) {
                return $role;
            }
        }

        return null;
    }

    public function permissionsOf(int $userId): array
    {
        $names = array_map(strval(...), array_keys($this->authManager->getPermissionsByUser($userId)));
        sort($names);

        return $names;
    }

    public function hasPermission(int $userId, Permission|string $permission): bool
    {
        return $this->authManager->checkAccess($userId, $permission instanceof Permission ? $permission->value : $permission);
    }
}
