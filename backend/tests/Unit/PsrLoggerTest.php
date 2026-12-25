<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\log\PsrLogger;
use Codeception\Test\Unit;
use stdClass;
use Yii;
use yii\log\Logger;

use function array_slice;

final class PsrLoggerTest extends Unit
{
    public function testForwardsToYiiUnderItsCategory(): void
    {
        $yiiLogger = Yii::getLogger();
        Yii::setLogger($log = new Logger());
        $logger = new PsrLogger('library');
        $logger->warning('Unknown {name} on {line}', ['name' => 'schema', 'line' => 12, 'object' => new stdClass()]);
        $logger->debug('Parsed');

        Yii::setLogger($yiiLogger);

        $messages = $log->messages;
        $this->assertSame(['Unknown schema on 12', Logger::LEVEL_WARNING, 'library'], array_slice($messages[0], 0, 3));
        $this->assertSame(['Parsed', Logger::LEVEL_TRACE, 'library'], array_slice($messages[1], 0, 3));
    }

    public function testKeepsWarningsAndAbove(): void
    {
        $logger = new PsrLogger();
        $logger->info('Fine');
        $logger->warning('Careful');
        $logger->critical('Broken');

        $this->assertSame(['Careful', 'Broken'], $logger->problems());
    }
}
