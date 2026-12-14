<?php

declare(strict_types=1);

namespace console\controllers;

use common\core\helpers\Env;
use common\domain\users\Role;
use common\domain\users\User;
use common\domain\users\UserStatus;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * Initial data.
 */
final class SeedController extends Controller
{
    /** Defaults to ADMIN_EMAIL. */
    public string $email = '';
    /** Defaults to ADMIN_PASSWORD. */
    public string $password = '';
    /** Defaults to ADMIN_NAME, then "Admin". */
    public string $name = '';

    public function options($actionID): array
    {
        return [...parent::options($actionID), 'email', 'password', 'name'];
    }

    /**
     * Creates the first admin (an active user with the admin role), unless a user with that
     * email already exists. `./yii seed/admin --email=... --password=...`, or ADMIN_* variables.
     */
    public function actionAdmin(): int
    {
        $email = $this->email !== '' ? $this->email : Env::string('ADMIN_EMAIL', '');
        $password = $this->password !== '' ? $this->password : Env::string('ADMIN_PASSWORD', '');
        $name = $this->name !== '' ? $this->name : Env::string('ADMIN_NAME', 'Admin');
        if ($email === '') {
            $this->stdout("No admin email (--email or ADMIN_EMAIL): nothing to do.\n");

            return ExitCode::OK;
        }
        if (User::findByEmail($email) instanceof \common\domain\users\User) {
            $this->stdout("{$email} already exists.\n");

            return ExitCode::OK;
        }
        $user = new User([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'status' => UserStatus::Active->value,
            'role' => Role::Admin->value,
        ]);
        $user->setScenario(User::SCENARIO_ADMIN_CREATE);
        if (!$user->save()) {
            $this->stderr('Admin not created: ' . json_encode($user->getErrors(), JSON_UNESCAPED_UNICODE) . "\n");

            return ExitCode::DATAERR;
        }
        $this->stdout("Admin {$email} created.\n");

        return ExitCode::OK;
    }
}
