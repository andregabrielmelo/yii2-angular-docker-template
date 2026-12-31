<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\exceptions\ValidationException;
use app\domain\users\enums\Role;
use app\domain\users\enums\UserStatus;
use app\domain\users\models\User;
use app\domain\users\services\UserServiceInterface;
use Override;
use tests\Support\TestCase;
use Yii;

/**
 * A user's roles and permissions: RBAC assignments, set through UserService and read from User.
 */
final class UserRolesTest extends TestCase
{
    /** Someone other than the user being changed, so the own-account rules don't apply. */
    private const int ANOTHER_ADMIN = 0;

    private UserServiceInterface $users;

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

        $this->users->updateUser($user, [], null, [Role::User->value], self::ANOTHER_ADMIN);

        $this->assertSame([Role::User->value], $user->roles);
        $this->assertSame([Role::User->value], array_keys(Yii::$app->authManager->getRolesByUser($user->id)));
    }

    public function testRolesLeftOutStayAsTheyAre(): void
    {
        $user = $this->user([Role::Admin->value]);

        $this->users->updateUser($user, ['name' => 'Another name'], null, null, self::ANOTHER_ADMIN);

        $this->assertSame([Role::Admin->value], $user->roles);
    }

    public function testRolesMustBeAListOfKnownRoles(): void
    {
        $user = $this->user();
        foreach ([[], ['owner'], ['user', 'owner'], 'admin'] as $roles) {
            try {
                $this->users->updateUser($user, [], null, $roles, self::ANOTHER_ADMIN);
                $this->fail('Expected a ValidationException for ' . json_encode($roles, JSON_THROW_ON_ERROR));
            } catch (ValidationException $e) {
                $this->assertSame(['roles'], array_keys($e->errors), json_encode($roles, JSON_THROW_ON_ERROR));
            }
        }
        $this->assertSame([Role::User->value], $user->roles, 'nothing changed');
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

        return $this->users->createUser(
            ['name' => "User $count", 'email' => "roles$count@example.com", 'status' => UserStatus::Active->value],
            'long-enough-password',
            $roles,
        );
    }

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->users = Yii::$container->get(UserServiceInterface::class);
    }
}
