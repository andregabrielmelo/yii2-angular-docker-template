<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\components\RequestId;
use tests\Support\TestCase;

/**
 * A request keeps one id: the log lines, the audit rows and the response header must agree.
 */
final class RequestIdTest extends TestCase
{
    public function testEveryReadGivesTheSameId(): void
    {
        // Component's magic getter calls getId() on every read: the id must not change.
        $requestId = new RequestId();

        $this->assertMatchesRegularExpression('/^[0-9a-f]{32}$/', $requestId->id);
        $this->assertSame($requestId->id, $requestId->id);
        $this->assertSame($requestId->id, $requestId->getId());
    }
}
