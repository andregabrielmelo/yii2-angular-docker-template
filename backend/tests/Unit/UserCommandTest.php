<?php

declare(strict_types=1);

namespace tests\Unit;

use app\commands\UserController;
use app\domain\users\enums\Role;
use app\domain\users\enums\UserStatus;
use app\domain\users\services\UserServiceInterface;
use tests\Support\TestCase;
use Yii;
use yii\console\ExitCode;

/**
 * `bin/yii user/assign-role`: how the first admin gets their role on a fresh database.
 */
final class UserCommandTest extends TestCase
{
    public function testItGivesTheUserTheRole(): void
    {
        $user = Yii::$container->get(UserServiceInterface::class)->createUser(
            ['name' => 'First', 'email' => 'first@example.com', 'status' => UserStatus::Active->value],
            'long-enough-password',
            null,
        );

        $this->assertSame(ExitCode::OK, $this->command()->actionAssignRole(' First@Example.com ', Role::Admin->value));
        $this->assertSame(ExitCode::OK, $this->command()->actionAssignRole('first@example.com', Role::Admin->value), 'twice is fine');

        $this->assertArrayHasKey(Role::Admin->value, Yii::$app->authManager->getRolesByUser($user->id));
    }

    public function testAnUnknownRoleOrEmailIsADataError(): void
    {
        $this->assertSame(ExitCode::DATAERR, $this->command()->actionAssignRole('nobody@example.com', Role::Admin->value));
        $this->assertSame(ExitCode::DATAERR, $this->command()->actionAssignRole('nobody@example.com', 'owner'));
    }

    private function command(): UserController
    {
        return new UserController('user', Yii::$app, Yii::$app->authManager);
    }
}
