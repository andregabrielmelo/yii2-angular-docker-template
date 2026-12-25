<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\auth\AuthorizationServiceInterface;
use app\core\auth\RbacAuthorizationService;
use app\domain\users\Permission;
use app\domain\users\Role;
use app\domain\users\User;
use app\domain\users\UserStatus;
use Codeception\Test\Unit;
use LogicException;
use Yii;
use yii\di\Instance;
use yii\rbac\ManagerInterface;

/**
 * The authorization service over the RBAC tables, which composer test syncs before the suites.
 */
final class RbacAuthorizationServiceTest extends Unit
{
    private AuthorizationServiceInterface $service;
    private ManagerInterface $manager;

    protected function _before(): void
    {
        $this->manager = Yii::$container->get(ManagerInterface::class);
        $this->service = Yii::$container->get(AuthorizationServiceInterface::class);
    }

    public function testTheContainerGivesTheRbacService(): void
    {
        $this->assertInstanceOf(RbacAuthorizationService::class, $this->service);
        $this->assertSame(Instance::ensure('authManager', ManagerInterface::class), $this->manager);
    }

    public function testAssigningARoleReplacesTheOtherOne(): void
    {
        $user = $this->user(Role::User);
        $this->assertSame(Role::User, $this->service->roleOf($user->id));

        $this->service->assignRole($user->id, Role::Admin);
        $this->service->assignRole($user->id, Role::Admin);

        $this->assertSame(Role::Admin, $this->service->roleOf($user->id));
        $this->assertSame(['admin'], array_keys($this->manager->getRolesByUser($user->id)));
    }

    public function testPermissionsComeFromTheRole(): void
    {
        $user = $this->user(Role::User);
        $admin = $this->user(Role::Admin);

        $this->assertSame([], $this->service->permissionsOf($user->id));
        $this->assertSame(['users:read', 'users:write'], $this->service->permissionsOf($admin->id));
        $this->assertFalse($this->service->hasPermission($user->id, Permission::UsersRead));
        $this->assertTrue($this->service->hasPermission($admin->id, Permission::UsersWrite));
        $this->assertTrue($this->service->hasPermission($admin->id, 'users:read'));
    }

    public function testAUserWithoutARoleHasNothing(): void
    {
        $this->assertNull($this->service->roleOf(PHP_INT_MAX));
        $this->assertSame([], $this->service->permissionsOf(PHP_INT_MAX));
    }

    public function testARoleMustBeSyncedFirst(): void
    {
        $user = $this->user(Role::User);
        $role = $this->manager->getRole(Role::Admin->value);
        $this->assertNotNull($role);
        $this->manager->remove($role);

        $this->expectException(LogicException::class);
        $this->service->assignRole($user->id, Role::Admin);
    }

    private function user(Role $role): User
    {
        static $count = 0;
        ++$count;
        $user = new User([
            'name' => "Authorization $count",
            'email' => "authorization$count@example.com",
            'password' => 'long-enough-password',
            'status' => UserStatus::Active->value,
            'role' => $role->value,
        ]);
        $this->assertTrue($user->save(), json_encode($user->getErrors(), JSON_THROW_ON_ERROR));

        return $user;
    }
}
