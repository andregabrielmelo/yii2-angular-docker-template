<?php

declare(strict_types=1);

namespace console\controllers;

use common\domain\users\Rbac;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * Roles and permissions.
 */
final class RbacController extends Controller
{
    /**
     * Writes the Role and Permission enums (common/domain/users) to the RBAC tables.
     */
    public function actionSync(): int
    {
        $changes = Rbac::sync();
        $this->stdout($changes === [] ? "Roles and permissions are up to date.\n" : implode("\n", $changes) . "\n");

        return ExitCode::OK;
    }
}
