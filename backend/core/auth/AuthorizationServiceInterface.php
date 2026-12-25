<?php

declare(strict_types=1);

namespace app\core\auth;

use app\domain\users\Permission;
use app\domain\users\Role;
use LogicException;

/**
 * Who may do what: each user's role, and the permissions it gives them (ADR 017). config/common.php
 * binds it to RbacAuthorizationService. Controllers check the signed-in user with
 * Yii::$app->user->can(), which reads the same RBAC data.
 */
interface AuthorizationServiceInterface
{
    /**
     * Gives a user exactly this role, replacing any other.
     *
     * @throws LogicException when the role isn't in the RBAC tables yet (run ./yii rbac/sync)
     */
    public function assignRole(int $userId, Role $role): void;

    /**
     * The user's role, if they have one.
     */
    public function roleOf(int $userId): ?Role;

    /**
     * Every permission the user has, sorted: what the frontend shows and hides things by.
     *
     * @return list<string>
     */
    public function permissionsOf(int $userId): array;

    /**
     * Whether the user has this permission, for code that checks someone other than the
     * signed-in user (controllers use Yii::$app->user->can()).
     */
    public function hasPermission(int $userId, Permission|string $permission): bool;
}
