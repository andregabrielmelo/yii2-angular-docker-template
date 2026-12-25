<?php

declare(strict_types=1);

namespace tests\Support;

use app\core\auth\JwtIssuer;
use app\domain\users\Role;
use app\domain\users\User;
use app\domain\users\UserStatus;
use Codeception\Actor;
use Yii;
use yii\di\Instance;
use yii\rbac\ManagerInterface;
use yii\symfonymailer\Message;

final class FunctionalTester extends Actor
{
    use _generated\FunctionalTesterActions;

    public const string PASSWORD = 'correct-horse-battery';

    /**
     * An active user (password self::PASSWORD) with the given role.
     *
     * @param array<string, mixed> $attributes
     */
    public function haveUser(array $attributes = [], Role $role = Role::User): User
    {
        static $count = 0;
        ++$count;
        $user = new User([
            'name' => 'User ' . $count,
            'email' => "user$count." . bin2hex(random_bytes(3)) . '@example.com',
            'password' => self::PASSWORD,
            'status' => UserStatus::Active->value,
            'role' => $role->value,
            ...$attributes,
        ]);
        $this->assertTrue($user->save(), json_encode($user->getErrors(), JSON_THROW_ON_ERROR));
        $user->refresh();

        return $user;
    }

    /**
     * Signs in as a new user with the given role; requests then carry their access token.
     */
    public function amSignedInAs(Role $role = Role::User): User
    {
        $user = $this->haveUser(role: $role);
        $this->amBearerOf($user);

        return $user;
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

    /**
     * Sends a fresh access token of this user.
     */
    public function amBearerOf(User $user): string
    {
        $user->refresh();
        $token = Instance::ensure('jwt', JwtIssuer::class)->issue($user->id, $user->token_version)->value;
        $this->amAuthenticatedAs($token);

        return $token;
    }

    public function amAuthenticatedAs(string $token): void
    {
        $this->haveHttpHeader('Authorization', 'Bearer ' . $token);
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
