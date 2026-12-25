<?php

declare(strict_types=1);

namespace tests\Unit;

use app\domain\users\Permission;
use app\domain\users\Rbac;
use app\domain\users\Role;
use app\domain\users\RoleRule;
use app\domain\users\User;
use app\domain\users\UserStatus;
use Codeception\Test\Unit;
use yii\base\NotSupportedException;

/**
 * Roles as default roles (ADR 014): the RBAC tables hold the enums, and RoleRule gives each user
 * the role their role column names.
 */
final class RbacTest extends Unit
{
    public function testTheTablesMatchTheEnums(): void
    {
        // composer test synced them before the suites ran.
        $this->assertSame([], Rbac::sync());

        $manager = Rbac::manager();
        $this->assertSame(Role::values(), $manager->getDefaultRoles());
        $this->assertInstanceOf(RoleRule::class, $manager->getRule(RoleRule::NAME));
        foreach (Role::cases() as $role) {
            $this->assertSame(RoleRule::NAME, $manager->getRole($role->value)?->ruleName);
        }
    }

    public function testAUserHasTheRoleOfTheirColumn(): void
    {
        $manager = Rbac::manager();
        $user = $this->user(Role::User);
        $admin = $this->user(Role::Admin);

        $this->assertSame(['user'], array_keys($manager->getRolesByUser($user->id)));
        $this->assertSame(['admin'], array_keys($manager->getRolesByUser($admin->id)));
        $this->assertFalse($manager->checkAccess($user->id, Permission::UsersRead->value));
        $this->assertTrue($manager->checkAccess($admin->id, Permission::UsersWrite->value));
        $this->assertSame([], $user->permissionNames());
        $this->assertSame(['users:read', 'users:write'], $admin->permissionNames());
    }

    public function testNewUsersGetTheUserRole(): void
    {
        $user = new User(['name' => 'Ana', 'email' => 'ana@example.com', 'password' => 'long-enough-password']);
        $this->assertTrue($user->save());

        $this->assertSame(Role::User->value, $user->role);
        $this->assertSame(Role::User->value, User::findOne($user->id)?->role);
    }

    public function testNoOneHasARoleOfAnUnknownUser(): void
    {
        $this->assertSame([], Rbac::manager()->getRolesByUser(PHP_INT_MAX));
        $this->assertFalse(Rbac::manager()->checkAccess(PHP_INT_MAX, Permission::UsersRead->value));
    }

    public function testRolesAreNotAssigned(): void
    {
        $manager = Rbac::manager();
        $role = $manager->getRole(Role::Admin->value);
        $this->assertNotNull($role);

        $this->expectException(NotSupportedException::class);
        $manager->assign($role, $this->user(Role::User)->id);
    }

    private function user(Role $role): User
    {
        static $count = 0;
        ++$count;
        $user = new User([
            'name' => "Rbac {$count}",
            'email' => "rbac{$count}@example.com",
            'password' => 'long-enough-password',
            'status' => UserStatus::Active->value,
            'role' => $role->value,
        ]);
        $this->assertTrue($user->save(), json_encode($user->getErrors(), JSON_THROW_ON_ERROR));

        return $user;
    }
}
