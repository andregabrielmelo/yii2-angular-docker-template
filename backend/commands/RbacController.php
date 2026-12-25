<?php

declare(strict_types=1);

namespace app\commands;

use app\domain\users\Permission;
use app\domain\users\Role;
use yii\console\Controller;
use yii\console\ExitCode;
use yii\rbac\ManagerInterface;

/**
 * Roles and permissions.
 */
final class RbacController extends Controller
{
    public function __construct(
        $id,
        $module,
        private readonly ManagerInterface $authManager,
        $config = [],
    ) {
        parent::__construct($id, $module, $config);
    }

    /**
     * Writes the Role and Permission enums to the RBAC tables: adds and updates roles and
     * permissions, sets each role's permissions, and removes the ones the enums no longer have
     * (with their assignments). Safe to repeat; runs on start, on deploy and before the tests.
     */
    public function actionSync(): int
    {
        $changes = [];
        foreach (Permission::cases() as $permission) {
            $changes = [...$changes, ...$this->upsert($permission)];
        }
        foreach (Role::cases() as $role) {
            $changes = [...$changes, ...$this->upsert($role), ...$this->syncPermissionsOf($role)];
        }
        $changes = [...$changes, ...$this->removeUnknown()];

        $this->stdout($changes === [] ? "Roles and permissions are up to date.\n" : implode("\n", $changes) . "\n");

        return ExitCode::OK;
    }

    /**
     * @return list<string>
     */
    private function upsert(Permission|Role $definition): array
    {
        $isRole = $definition instanceof Role;
        $item = $isRole ? $this->authManager->createRole($definition->value) : $this->authManager->createPermission($definition->value);
        $item->description = $definition->description();
        $existing = $isRole ? $this->authManager->getRole($item->name) : $this->authManager->getPermission($item->name);
        if ($existing === null) {
            $this->authManager->add($item);

            return ["added $item->name"];
        }
        if ($existing->description !== $item->description) {
            $this->authManager->update($item->name, $item);

            return ["updated $item->name"];
        }

        return [];
    }

    /**
     * Sets the role's children to exactly Role::permissions().
     *
     * @return list<string>
     */
    private function syncPermissionsOf(Role $role): array
    {
        $item = $this->authManager->getRole($role->value);
        if ($item === null) {
            return [];
        }
        $changes = [];
        $wanted = array_map(static fn(Permission $p): string => $p->value, $role->permissions());
        $current = array_keys($this->authManager->getChildren($role->value));
        foreach (array_diff($current, $wanted) as $name) {
            $child = $this->authManager->getPermission((string) $name) ?? $this->authManager->getRole((string) $name);
            if ($child !== null) {
                $this->authManager->removeChild($item, $child);
                $changes[] = "$role->value: removed $name";
            }
        }
        foreach (array_diff($wanted, $current) as $name) {
            $child = $this->authManager->getPermission($name);
            if ($child !== null) {
                $this->authManager->addChild($item, $child);
                $changes[] = "$role->value: added $name";
            }
        }

        return $changes;
    }

    /**
     * @return list<string>
     */
    private function removeUnknown(): array
    {
        $changes = [];
        $roles = Role::values();
        foreach ($this->authManager->getRoles() as $name => $item) {
            if (!in_array($name, $roles, true)) {
                $this->authManager->remove($item);
                $changes[] = "removed role $name";
            }
        }
        $permissions = array_column(Permission::cases(), 'value');
        foreach ($this->authManager->getPermissions() as $name => $item) {
            if (!in_array($name, $permissions, true)) {
                $this->authManager->remove($item);
                $changes[] = "removed permission $name";
            }
        }

        return $changes;
    }
}
