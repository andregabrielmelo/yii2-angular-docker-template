<?php

declare(strict_types=1);

namespace tests\Unit;

use Codeception\Test\Unit;
use yii\db\Connection;
use yii\di\Instance;
use yii\log\Dispatcher;
use yii\log\Target;

/**
 * Settings whose loss once went unnoticed: the suites' database, and the request variables the
 * log files may record.
 */
final class ConfigTest extends Unit
{
    public function testTheTestsRunOnTheTestDatabase(): void
    {
        $this->assertSame(env('DB_TEST_DSN'), Instance::ensure('db', Connection::class)->dsn);
        $this->assertNotSame(env('DB_DSN'), env('DB_TEST_DSN'));
    }

    public function testTheLogFilesRecordTheQueryStringAndNoOtherRequestVariable(): void
    {
        $targets = Instance::ensure('log', Dispatcher::class)->targets;
        $this->assertNotEmpty($targets);
        foreach ($targets as $name => $target) {
            $this->assertInstanceOf(Target::class, $target);
            $this->assertSame([], array_values(array_diff($target->logVars, ['_GET'])), "Log target $name");
        }
    }
}
