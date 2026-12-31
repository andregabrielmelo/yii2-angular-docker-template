<?php

declare(strict_types=1);

namespace tests\Unit;

use app\domain\users\enums\Permission;
use app\domain\users\enums\Resource;
use tests\Support\TestCase;

/**
 * Permission and Resource stay in step: every permission is `<resource>:<action>` of a known resource.
 */
final class PermissionTest extends TestCase
{
    public function testEveryPermissionBelongsToAResource(): void
    {
        $resources = [];
        foreach (Permission::values() as $permission) {
            $this->assertMatchesRegularExpression('/^[a-z-]+:[a-z]+$/', $permission);
            $resources[] = explode(':', $permission)[0];
        }

        $this->assertSame([], array_values(array_diff($resources, Resource::values())));
    }
}
