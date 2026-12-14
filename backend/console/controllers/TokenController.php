<?php

declare(strict_types=1);

namespace console\controllers;

use common\core\auth\RefreshTokenService;
use yii\console\Controller;
use yii\console\ExitCode;
use yii\di\Instance;

/**
 * Refresh token housekeeping.
 */
final class TokenController extends Controller
{
    /**
     * Deletes expired and revoked refresh tokens. Run it daily (cron, a scheduled job).
     */
    public function actionPrune(): int
    {
        $count = Instance::ensure('refreshTokens', RefreshTokenService::class)->prune();
        $this->stdout("Deleted {$count} refresh tokens.\n");

        return ExitCode::OK;
    }
}
