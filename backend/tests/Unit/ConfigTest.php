<?php

declare(strict_types=1);

namespace tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Symfony\Component\Mailer\Exception\ExceptionInterface as MailerException;
use tests\Support\TestCase;
use Yii;
use yii\db\StaleObjectException;
use yii\helpers\ArrayHelper;
use yii\log\Logger;
use yii\log\Target;
use yii\web\Application;

/**
 * Settings whose loss once went unnoticed: the suites' database, the request variables the log
 * files may record, and a mailer DSN that only failed once a request needed the mailer.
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

    /**
     * What Yii's ErrorHandler logs for each exception (logException()'s categories): a client's
     * mistake is answered and recorded in the request log, so only a real failure reaches the
     * error file, and none of them the warning file.
     */
    public function testTheErrorFilesKeepOnlyRealFailures(): void
    {
        $logged = static fn(string $category): array => ['exception', Logger::LEVEL_ERROR, $category, 0.0];
        $messages = [
            'not found' => $logged('yii\\web\\HttpException:404'),
            'invalid' => $logged('yii\\web\\HttpException:422'),
            'stale' => $logged(StaleObjectException::class),
            'request line' => ['request', Logger::LEVEL_INFO, 'request', 0.0],
            'bad gateway' => $logged('yii\\web\\HttpException:502'),
            'bug' => $logged(RuntimeException::class),
        ];

        $kept = [];
        foreach (['errorFile', 'warningFile'] as $name) {
            $target = Yii::$app->log->targets[$name];
            $kept[$name] = array_keys(Target::filterMessages($messages, $target->getLevels(), $target->categories, $target->except));
        }

        $this->assertSame(['errorFile' => ['bad gateway', 'bug'], 'warningFile' => []], $kept);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badMailerDsns(): iterable
    {
        yield 'a typo' => ['smtp::resend:key@smtp.example.com:465'];
        yield 'a scheme whose bridge is not installed' => ['resend://key@default'];
    }

    #[DataProvider('badMailerDsns')]
    public function testABadMailerDsnStopsTheAppAtStartup(string $dsn): void
    {
        /** @var array<string, mixed> $config */
        $config = require __DIR__ . '/../_config/test.php';
        $app = Yii::$app;
        $this->expectException(MailerException::class);
        try {
            new Application(ArrayHelper::merge($config, ['components' => ['mailer' => ['transport' => ['dsn' => $dsn]]]]));
        } finally {
            Yii::$app = $app;
        }
    }
}
