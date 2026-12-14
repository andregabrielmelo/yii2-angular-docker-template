<?php

declare(strict_types=1);

namespace tests\Unit;

use Codeception\Test\Unit;
use common\core\log\JsonStreamTarget;
use RuntimeException;
use yii\log\Logger;

final class JsonStreamTargetTest extends Unit
{
    public function testWritesOneJsonObjectPerMessage(): void
    {
        $stream = tempnam(sys_get_temp_dir(), 'log');
        $target = new JsonStreamTarget(['stream' => $stream]);
        $target->messages = [
            ['Cache warmed', Logger::LEVEL_INFO, 'application', 1_797_256_000.25],
            [['status' => 200], Logger::LEVEL_INFO, 'request', 1_797_256_000.5],
            [new RuntimeException('boom'), Logger::LEVEL_ERROR, 'app', 1_797_256_001.0],
        ];
        $target->export();

        $lines = array_map(
            static fn(string $line): mixed => json_decode($line, true, flags: JSON_THROW_ON_ERROR),
            file((string) $stream, FILE_IGNORE_NEW_LINES) ?: [],
        );
        unlink((string) $stream);

        $this->assertCount(3, $lines);
        $this->assertSame('2026-12-14T13:46:40.250+00:00', $lines[0]['time']);
        $this->assertSame(['info', 'application', 'Cache warmed'], [$lines[0]['level'], $lines[0]['category'], $lines[0]['message']]);
        $this->assertSame(['status' => 200], $lines[1]['context']);
        $this->assertSame('boom', $lines[2]['message']);
        $this->assertSame(RuntimeException::class, $lines[2]['exception']['class']);
        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $lines[2]['requestId']);
    }

    public function testLogsNoContextVariables(): void
    {
        $this->assertSame([], new JsonStreamTarget()->logVars, '$_SERVER holds the secrets from the environment');
    }
}
