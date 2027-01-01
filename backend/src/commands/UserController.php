<?php

declare(strict_types=1);

namespace app\commands;

use app\domain\users\enums\Role;
use app\domain\users\models\User;
use Exception;
use yii\base\Module;
use yii\console\Controller;
use yii\console\ExitCode;
use yii\rbac\ManagerInterface;

/**
 * Users, from the server: how the first admin gets their role.
 */
final class UserController extends Controller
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
     * Gives a role to the user with this email (`bin/yii user/assign-role you@example.com admin`).
     * Sign up and confirm the address first. Assigns through the authManager, not UserService:
     * that one needs the web-only jwt component.
     *
     * @throws Exception
     */
    public function actionAssignRole(string $email, string $role): int
    {
        $roleCase = Role::tryFrom($role);
        if ($roleCase === null) {
            $this->stderr("Unknown role $role. Roles: " . implode(', ', Role::values()) . "\n");

            return ExitCode::DATAERR;
        }
        $user = User::find()->notDeleted()->byEmail($email)->one();
        if ($user === null) {
            $this->stderr("No user has the email $email.\n");

            return ExitCode::DATAERR;
        }
        $item = $this->authManager->getRole($roleCase->value);
        if ($item === null) {
            $this->stderr("Role $role isn't in the RBAC tables: run bin/yii rbac/sync.\n");

            return ExitCode::CONFIG;
        }
        if ($this->authManager->getAssignment($roleCase->value, $user->id) === null) {
            $this->authManager->assign($item, $user->id);
        }
        $this->stdout("$email has the role $role.\n");

        return ExitCode::OK;
    }
}
