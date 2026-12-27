<?php

declare(strict_types=1);

namespace tests\Support;

use app\core\enums\Role;
use app\core\enums\UserStatus;
use app\core\models\User;
use app\core\services\UserServiceInterface;
use Codeception\Actor;
use Yii;
use yii\rbac\ManagerInterface;
use yii\symfonymailer\Message;

final class FunctionalTester extends Actor
{
    use _generated\FunctionalTesterActions;

    public const string PASSWORD = 'correct-horse-battery';

    /**
     * Signs in as a new user with the given roles (Role::User when none); requests then carry
     * their access token.
     */
    public function amSignedInAs(Role ...$roles): User
    {
        $user = $this->haveUser([], ...$roles);
        $this->amBearerOf($user);

        return $user;
    }

    /**
     * An active user (password self::PASSWORD) with the given roles (Role::User when none).
     *
     * @param array<string, mixed> $attributes
     */
    public function haveUser(array $attributes = [], Role ...$roles): User
    {
        static $count = 0;
        ++$count;
        $user = new User([
            'name' => 'User ' . $count,
            'email' => "user$count." . bin2hex(random_bytes(3)) . '@example.com',
            'password' => self::PASSWORD,
            'status' => UserStatus::Active->value,
            'roles' => array_column($roles === [] ? [Role::User] : $roles, 'value'),
            ...$attributes,
        ]);
        $this->assertTrue($user->save(), json_encode($user->getErrors(), JSON_THROW_ON_ERROR));
        $user->refresh();

        return $user;
    }

    /**
     * Sends a fresh access token of this user.
     */
    public function amBearerOf(User $user): string
    {
        $user->refresh();
        $token = Yii::$container->get(UserServiceInterface::class)->generateAccessToken($user)['access_token'];
        $this->amAuthenticatedAs($token);

        return $token;
    }

    public function amAuthenticatedAs(string $token): void
    {
        $this->haveHttpHeader('Authorization', 'Bearer ' . $token);
    }

    /**
     * Signs in as a new user holding exactly these permissions (created when missing), for
     * endpoints whose permissions aren't in the Permission enum, such as the test resources.
     */
    public function amSignedInWith(string ...$permissions): User
    {
        $user = $this->haveUser();
        $manager = Yii::$container->get(ManagerInterface::class);
        foreach ($permissions as $name) {
            $permission = $manager->getPermission($name);
            if ($permission === null) {
                $permission = $manager->createPermission($name);
                $manager->add($permission);
            }
            $manager->assign($permission, $user->id);
        }
        $this->amBearerOf($user);

        return $user;
    }

    public function amAnonymous(): void
    {
        $this->deleteHeader('Authorization');
    }

    /**
     * The decoded JSON body of the last response.
     *
     * @return array<mixed>
     */
    public function grabJson(): array
    {
        $json = json_decode($this->grabResponse(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertIsArray($json);

        return $json;
    }

    /**
     * The token in the link of the last email sent (confirmation, password reset).
     */
    public function grabTokenFromLastEmail(): string
    {
        $message = $this->grabLastSentEmail();
        $this->assertInstanceOf(Message::class, $message);
        $text = (string) $message->getSymfonyEmail()->getTextBody();
        $this->assertSame(1, preg_match('~/auth/[a-z-]+#token=([A-Za-z0-9_-]+)~', $text, $matches), $text);

        return $matches[1] ?? '';
    }
}
