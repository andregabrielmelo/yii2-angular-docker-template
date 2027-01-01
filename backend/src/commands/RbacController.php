<?php

declare(strict_types=1);

namespace app\commands;

use app\domain\users\enums\Permission;
use app\domain\users\enums\Role;
use Exception;
use LogicException;
use yii\base\Module;
use yii\console\Controller;
use yii\console\ExitCode;
use yii\rbac\ManagerInterface;

/**
 * Roles and permissions.
 */
final class RbacController extends Controller
{
    public function __construct(
        string $id,
        Module $module,
        private readonly ManagerInterface $authManager,
        array $config = [],
    ) {
        parent::__construct($id, $module, $config);
    }

    /**
     * Writes the Role and Permission enums to the RBAC tables: adds and updates roles and
     * permissions, sets each role's permissions, and removes the ones the enums no longer have
     * (with their assignments). Safe to repeat; runs on start, on deploy and before the tests.
     *
     * @throws Exception
     */
    public function actionSync(): int
    {
        // Permissions: add the missing ones, update changed descriptions.
        foreach (Permission::cases() as $permission) {
            $databasePermission = $this->authManager->createPermission($permission->value);
            $databasePermission->description = $permission->getDescription();

            if ($this->authManager->getPermission($permission->value) === null) {
                $this->authManager->add($databasePermission);
                $this->stdout("added permission $databasePermission->name\n");
            } else {
                $this->authManager->update($databasePermission->name, $databasePermission);
                $this->stdout("updated permission $databasePermission->name\n");
            }
        }

        // Roles: the same, then make each role's children exactly Role::permissions().
        foreach (Role::cases() as $role) {
            $item = $this->authManager->createRole($role->value);
            $item->description = $role->getDescription();

            if ($this->authManager->getRole($role->value) === null) {
                $this->authManager->add($item);
                $this->stdout("added role $item->name\n");
            } else {
                $this->authManager->update($item->name, $item);
                $this->stdout("updated role $item->name\n");
            }

            $wantedPermissions = array_column($role->getPermissions(), 'value');
            $currentPermissions = array_keys($this->authManager->getChildren($role->value));

            foreach (array_diff($currentPermissions, $wantedPermissions) as $name) {
                $databasePermission = $this->authManager->getPermission($name) ?? throw new LogicException("Permission '$name' does not exist");
                $this->authManager->removeChild($item, $databasePermission);
                $this->stdout("$role->value: removed $name\n");
            }
            foreach (array_diff($wantedPermissions, $currentPermissions) as $name) {
                // Every permission was added above, so it exists.
                $databasePermission = $this->authManager->getPermission($name) ?? throw new LogicException("permission $name is missing");
                $this->authManager->addChild($item, $databasePermission);
                $this->stdout("$role->value: added $name\n");
            }
        }

        // Remove what the enums no longer have. remove() also drops assignments and child links.
        $permissionsToRemove = array_diff_key($this->authManager->getPermissions(), array_flip(Permission::values()));
        foreach ($permissionsToRemove as $name => $permission) {
            $this->authManager->remove($permission);
            $this->stdout("removed permission $name\n");
        }

        $rolesToRemove = array_diff_key($this->authManager->getRoles(), array_flip(Role::values()));
        foreach ($rolesToRemove as $name => $role) {
            $this->authManager->remove($role);
            $this->stdout("removed role $name\n");
        }

        return ExitCode::OK;
    }
}
