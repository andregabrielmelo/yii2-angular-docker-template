<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\auth\Jwt;
use app\domain\users\enums\UserStatus;
use app\domain\users\models\User;
use app\domain\users\services\UserServiceInterface;
use Lcobucci\JWT\UnencryptedToken;
use Override;
use tests\Support\TestCase;
use Yii;

/**
 * The access token's subject: UserService writes it, User reads it (active users only).
 */
final class UserAccessTokenTest extends TestCase
{
    private User $user;
    private Jwt $jwt;
    private UserServiceInterface $users;

    public function testATokenItIssuedFindsTheUser(): void
    {
        $issued = $this->users->generateAccessToken($this->user);

        $this->assertSame(['Bearer', $this->jwt->ttl], [$issued['token_type'], $issued['expires_in']]);
        $identity = User::findIdentityByAccessToken($this->load($issued['access_token']));
        $this->assertNotNull($identity);
        $this->assertSame($this->user->id, $identity->id);
    }

    private function load(string $token): UnencryptedToken
    {
        $loaded = $this->jwt->loadToken($token);
        $this->assertNotNull($loaded);

        return $loaded;
    }

    public function testADisabledUserIsNotFound(): void
    {
        $token = $this->load($this->users->generateAccessToken($this->user)['access_token']);
        $this->user->status = UserStatus::Disabled->value;
        $this->user->save(false);

        $this->assertNull(User::findIdentityByAccessToken($token));
    }

    public function testASubjectThatIsntAnIdFindsNoOne(): void
    {
        $id = (string) $this->user->id;

        $this->assertNull(User::findIdentityByAccessToken($this->load($this->jwt->issue("$id-x"))));
        $this->assertNull(User::findIdentityByAccessToken($this->load($this->jwt->issue('0x1'))));
    }

    public function testTheRawStringFindsNoOne(): void
    {
        $this->assertNull(User::findIdentityByAccessToken($this->users->generateAccessToken($this->user)['access_token']));
    }

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        $this->jwt = Yii::$app->jwt;
        $this->users = Yii::$container->get(UserServiceInterface::class);
        $this->user = $this->users->createUser(['name' => 'Ana', 'email' => 'ana@example.com', 'status' => UserStatus::Active->value], 'long-enough-password', null);
        $this->user->refresh();
    }
}
