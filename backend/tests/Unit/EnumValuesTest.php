<?php

declare(strict_types=1);

namespace tests\Unit;

use app\domain\users\enums\UserStatus;
use tests\Support\TestCase;

/**
 * The Values trait: a backed enum's values, in case order.
 */
final class EnumValuesTest extends TestCase
{
    public function testValuesAreTheCaseValuesInOrder(): void
    {
        $this->assertSame(['inactive', 'active', 'disabled'], UserStatus::values());
    }
}
