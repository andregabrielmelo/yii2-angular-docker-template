<?php

declare(strict_types=1);

namespace tests\Unit;

use Override;
use tests\Support\TestCase;
use yii\base\InvalidConfigException;

/**
 * env(), which reads $_ENV first and getenv() then.
 *
 * @SuppressWarnings("PHPMD.Superglobals") it writes $_ENV as the dotenv loader does
 */
final class GlobalFunctionsTest extends TestCase
{
    private const string NAME = 'TEST_ENV_VALUE';

    #[Override]
    protected function tearDown(): void
    {
        putenv(self::NAME);
        unset($_ENV[self::NAME]);
        parent::tearDown();
    }

    public function testReturnsTheVariable(): void
    {
        putenv(self::NAME . '=42');
        $this->assertSame('42', env(self::NAME));
    }

    public function testAnEmptyVariableIsAnEmptyString(): void
    {
        putenv(self::NAME . '=');
        $this->assertSame('', env(self::NAME));
    }

    public function testAnUnsetVariableIsAConfigurationError(): void
    {
        $this->expectException(InvalidConfigException::class);
        $this->expectExceptionMessageIsOrContains('The environment variable TEST_ENV_VALUE is not set.');
        env(self::NAME);
    }

    public function testReadsWhatTheDotenvLoaderWrote(): void
    {
        $_ENV[self::NAME] = 'from-file';
        $this->assertSame('from-file', env(self::NAME));

        putenv(self::NAME . '=from-process');
        $this->assertSame('from-file', env(self::NAME), '$_ENV comes first');
    }
}
