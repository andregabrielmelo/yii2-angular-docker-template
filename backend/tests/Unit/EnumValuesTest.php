<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\enums\UserStatus;
use Codeception\Test\Unit;

/**
 * The Values trait: a backed enum's values, in case order.
 */
final class EnumValuesTest extends Unit
{
    public function testValuesAreTheCaseValuesInOrder(): void
    {
        $this->assertSame(['inactive', 'active', 'disabled'], UserStatus::values());
    }
}
