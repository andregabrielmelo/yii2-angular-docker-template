<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\enums\Role;
use app\core\enums\UserStatus;
use app\core\models\User;
use Codeception\Test\Unit;
use yii\di\Instance;
use yii\rbac\ManagerInterface;

/**
 * A user's roles and permissions: RBAC assignments, read and written through the authManager.
 */
final class UserRolesTest extends Unit
{
    public function testANewUserIsAUser(): void
    {
        $user = $this->user();

        $this->assertSame([Role::User->value], $user->roles);
        $this->assertSame([], $user->permissions);
    }

    public function testRolesAreSetExactly(): void
    {
        $user = $this->user([Role::Admin->value, Role::User->value, Role::Admin->value]);
        $this->assertSame([Role::Admin->value, Role::User->value], $user->roles, 'in the enum order, without duplicates');

        $user->setScenario(User::SCENARIO_ADMIN_UPDATE);
        $user->roles = [Role::User->value];
        $this->assertTrue($user->save());

        $this->assertSame([Role::User->value], $user->roles);
        $this->assertSame([Role::User->value], array_keys(Instance::ensure('authManager', ManagerInterface::class)->getRolesByUser($user->id)));
    }

    public function testRolesLeftOutStayAsTheyAre(): void
    {
        $user = $this->user([Role::Admin->value]);

        $user->setScenario(User::SCENARIO_ADMIN_UPDATE);
        $user->name = 'Another name';
        $this->assertTrue($user->save());
        $this->assertSame([Role::Admin->value], $user->roles);
    }

    public function testRolesMustBeAListOfKnownRoles(): void
    {
        $user = $this->user();
        $user->setScenario(User::SCENARIO_ADMIN_UPDATE);
        foreach ([[], ['owner'], ['user', 'owner'], 'admin'] as $roles) {
            $user->roles = $roles;
            $this->assertFalse($user->validate(), json_encode($roles, JSON_THROW_ON_ERROR));
            $this->assertSame(['roles'], array_keys($user->getErrors()));
        }
    }

    public function testPermissionsComeSortedFromEveryRole(): void
    {
        $user = $this->user([Role::User->value, Role::Admin->value]);

        $expected = array_column(Role::Admin->getPermissions(), 'value');
        sort($expected);
        $this->assertSame($expected, $user->permissions);
    }

    /**
     * @param list<string>|null $roles
     */
    private function user(?array $roles = null): User
    {
        static $count = 0;
        ++$count;
        $user = new User(['scenario' => User::SCENARIO_ADMIN_CREATE]);
        $user->setAttributes(['name' => "User $count", 'email' => "roles$count@example.com", 'password' => 'long-enough-password', 'status' => UserStatus::Active->value]);
        if ($roles !== null) {
            $user->roles = $roles;
        }
        $this->assertTrue($user->save(), json_encode($user->getErrors(), JSON_THROW_ON_ERROR));

        return $user;
    }
}
