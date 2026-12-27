<?php

declare(strict_types=1);

namespace tests\Unit;

use tests\Support\TestCase;
use Yii;
use yii\log\Target;

/**
 * Settings whose loss once went unnoticed: the suites' database, and the request variables the
 * log files may record.
 */
final class ConfigTest extends TestCase
{
    public function testTheTestsRunOnTheTestDatabase(): void
    {
        $dsn = Yii::$app->db->dsn;
        $this->assertSame(env('DB_TEST_DSN'), $dsn);
        $this->assertStringEndsWith('_test', $dsn);
    }

    public function testTheLogFilesRecordTheQueryStringAndNoOtherRequestVariable(): void
    {
        $targets = Yii::$app->log->targets;
        $this->assertNotEmpty($targets);
        foreach ($targets as $name => $target) {
            $this->assertInstanceOf(Target::class, $target);
            $this->assertSame([], array_values(array_diff($target->logVars, ['_GET'])), "Log target $name");
        }
    }
}
