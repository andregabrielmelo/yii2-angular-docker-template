<?php

declare(strict_types=1);

namespace app\core\rbac;

use Override;
use yii\base\NotSupportedException;
use yii\rbac\DbManager;
use yii\rbac\Permission;
use yii\rbac\Role;

/**
 * yii\rbac\DbManager without assignments (ADR 014): every role is a default role, and the rule
 * attached to it decides whether a user has it ("Using Default Roles" in the Yii guide), so
 * there is no auth_assignment table. Roles, permissions, rules and checkAccess() work as in
 * DbManager; the user's role is kept where the rule reads it (app\domain\users\RoleRule reads
 * the user table's role column).
 */
class DefaultRoleManager extends DbManager
{
    /**
     * @return array{}
     */
    #[Override]
    public function getAssignments($userId): array
    {
        return [];
    }

    #[Override]
    public function getAssignment($roleName, $userId): null
    {
        return null;
    }

    /**
     * The default roles whose rule lets this user have them.
     *
     * @return array<string, Role>
     */
    #[Override]
    public function getRolesByUser($userId): array
    {
        if ($this->isEmptyUserId($userId)) {
            return [];
        }
        $roles = [];
        foreach ($this->defaultRoles as $name) {
            $role = $this->getRole($name);
            if ($role !== null && $this->executeRule($userId, $role, [])) {
                $roles[$name] = $role;
            }
        }

        return $roles;
    }

    /**
     * @return array<string, Permission>
     */
    #[Override]
    public function getPermissionsByUser($userId): array
    {
        $permissions = [];
        foreach (array_keys($this->getRolesByUser($userId)) as $name) {
            $permissions = [...$permissions, ...$this->getPermissionsByRole((string) $name)];
        }

        return $permissions;
    }

    #[Override]
    public function assign($role, $userId): never
    {
        throw self::noAssignments();
    }

    #[Override]
    public function revoke($role, $userId): never
    {
        throw self::noAssignments();
    }

    #[Override]
    public function revokeAll($userId): never
    {
        throw self::noAssignments();
    }

    #[Override]
    public function getUserIdsByRole($roleName): never
    {
        throw self::noAssignments();
    }

    #[Override]
    public function removeAllAssignments(): void
    {
        $this->checkAccessAssignments = [];
    }

    private static function noAssignments(): NotSupportedException
    {
        return new NotSupportedException('Roles are default roles decided by their rule: set the user\'s role instead of assigning one.');
    }
}
