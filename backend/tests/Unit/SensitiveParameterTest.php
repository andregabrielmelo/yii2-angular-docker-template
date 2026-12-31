<?php

declare(strict_types=1);

namespace tests\Unit;

use app\domain\users\enums\UserStatus;
use app\domain\users\models\User;
use app\domain\users\services\UserServiceInterface;
use Override;
use SensitiveParameter;
use tests\Support\TestCase;
use Throwable;
use Yii;

/**
 * Passwords and tokens never reach an exception's trace, which the error log writes, even where
 * PHP records the arguments (the development image does; production's php.ini doesn't).
 */
final class SensitiveParameterTest extends TestCase
{
    private UserServiceInterface $users;
    private string|false $ignoreArgs;

    public function testAFailedSignInHidesThePassword(): void
    {
        $this->assertTraceHides('wrong-password-123', fn(): User => $this->users->authenticate('ana@example.com', 'wrong-password-123'));
        $this->assertTraceHides('wrong-password-123', fn(): User => $this->users->authenticate('nobody@example.com', 'wrong-password-123'));
    }

    public function testABadResetLinkHidesTheTokenAndThePassword(): void
    {
        $this->assertTraceHides('not-a-real-token', fn(): User => $this->users->resetPassword('not-a-real-token', 'new-password-123'));
        $this->assertTraceHides('new-password-123', fn(): User => $this->users->resetPassword('not-a-real-token', 'new-password-123'));
    }

    public function testAWrongCurrentPasswordIsHidden(): void
    {
        $user = User::find()->byEmail('ana@example.com')->one();
        $this->assertInstanceOf(User::class, $user);

        $this->assertTraceHides('wrong-password-123', fn() => $this->users->changePassword($user, 'wrong-password-123', 'new-password-123'));
    }

    private function assertTraceHides(#[SensitiveParameter] string $secret, callable $call): void
    {
        try {
            $call();
        } catch (Throwable $e) {
            // The arguments themselves: getTraceAsString() cuts strings at 15 characters.
            $arguments = array_merge(...array_map(static fn(array $frame): array => $frame['args'] ?? [], $e->getTrace()));
            $this->assertNotEmpty($arguments, 'The trace records arguments.');
            $this->assertNotContains($secret, $arguments);

            return;
        }
        $this->fail('The call was expected to throw.');
    }

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();
        // Record arguments in traces, as the development image does, so the test means something.
        $this->ignoreArgs = ini_set('zend.exception_ignore_args', '0');
        $this->users = Yii::$container->get(UserServiceInterface::class);
        $this->users->createUser(['name' => 'Ana', 'email' => 'ana@example.com', 'status' => UserStatus::Active->value], 'long-enough-password', null);
    }

    #[Override]
    protected function tearDown(): void
    {
        if ($this->ignoreArgs !== false) {
            ini_set('zend.exception_ignore_args', $this->ignoreArgs);
        }
        parent::tearDown();
    }
}
