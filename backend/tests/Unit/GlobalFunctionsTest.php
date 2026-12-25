<?php

declare(strict_types=1);

namespace tests\Unit;

use Codeception\Test\Unit;
use yii\base\InvalidConfigException;

final class GlobalFunctionsTest extends Unit
{
    private const string NAME = 'TEST_ENV_VALUE';

    protected function _after(): void
    {
        putenv(self::NAME);
        unset($_ENV[self::NAME]);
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
        $this->expectExceptionMessage('The environment variable TEST_ENV_VALUE is not set.');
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
