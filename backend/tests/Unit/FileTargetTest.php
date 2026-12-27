<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\log\FileTarget;
use tests\Support\TestCase;
use Yii;

final class FileTargetTest extends TestCase
{
    public function testResolvesTheAlias(): void
    {
        $target = new FileTarget(['logFile' => '@runtime/logs/test.log']);

        $this->assertSame(Yii::getAlias('@runtime') . '/logs/test.log', $target->logFile);
    }

    public function testPrefixesTheDate(): void
    {
        $target = new FileTarget(['logFile' => '@runtime/logs/test.log', 'enableDatePrefix' => true]);

        $this->assertSame(Yii::getAlias('@runtime') . '/logs/' . date('Ymd') . '_test.log', $target->logFile);
    }

    public function testCreatesTheFolder(): void
    {
        $folder = Yii::getAlias('@runtime') . '/logs/' . 'test' . bin2hex(random_bytes(8));
        new FileTarget(['logFile' => $folder . '/app.log']);

        $this->assertDirectoryExists($folder);
        rmdir($folder);
    }
}
