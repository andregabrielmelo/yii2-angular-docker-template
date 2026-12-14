<?php

declare(strict_types=1);

namespace tests\Support\App;

use yii\rbac\CheckAccessInterface;

/**
 * Permissions of the TestIdentity users, without RBAC tables.
 */
final class TestAccessChecker implements CheckAccessInterface
{
    private const array PERMISSIONS = [
        1 => ['test-items:read', 'test-items:write'],
        2 => ['test-items:read'],
    ];

    /**
     * @param array<string, mixed> $params
     */
    public function checkAccess($userId, $permissionName, $params = []): bool
    {
        return \in_array($permissionName, self::PERMISSIONS[(int) $userId] ?? [], true);
    }
}
