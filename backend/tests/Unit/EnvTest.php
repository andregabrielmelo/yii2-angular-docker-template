<?php

declare(strict_types=1);

namespace tests\Unit;

use Codeception\Test\Unit;
use common\core\helpers\Env;
use yii\base\InvalidConfigException;

final class EnvTest extends Unit
{
    protected function _after(): void
    {
        putenv('TEST_ENV_VALUE');
    }

    public function testReadsTypedValues(): void
    {
        putenv('TEST_ENV_VALUE=42');
        $this->assertSame('42', Env::string('TEST_ENV_VALUE'));
        $this->assertSame(42, Env::int('TEST_ENV_VALUE'));

        putenv('TEST_ENV_VALUE=yes');
        $this->assertTrue(Env::bool('TEST_ENV_VALUE'));

        putenv('TEST_ENV_VALUE= a, b ,,c ');
        $this->assertSame(['a', 'b', 'c'], Env::list('TEST_ENV_VALUE'));
    }

    public function testFallsBackToTheDefault(): void
    {
        $this->assertSame('fallback', Env::string('TEST_ENV_VALUE', 'fallback'));
        $this->assertSame(5432, Env::int('TEST_ENV_VALUE', 5432));
        $this->assertFalse(Env::bool('TEST_ENV_VALUE', false));
        $this->assertSame([], Env::list('TEST_ENV_VALUE'));
    }

    public function testARequiredVariableMustBeSet(): void
    {
        $this->expectException(InvalidConfigException::class);
        $this->expectExceptionMessage('TEST_ENV_VALUE is required');
        Env::string('TEST_ENV_VALUE');
    }

    public function testAMalformedValueIsRejected(): void
    {
        putenv('TEST_ENV_VALUE=maybe');
        $this->expectException(InvalidConfigException::class);
        Env::bool('TEST_ENV_VALUE');
    }
}
