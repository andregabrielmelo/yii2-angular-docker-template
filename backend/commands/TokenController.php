<?php

declare(strict_types=1);

namespace app\commands;

use app\core\auth\RefreshTokenService;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * Refresh token housekeeping.
 */
final class TokenController extends Controller
{
    public function __construct(
        $id,
        $module,
        private readonly RefreshTokenService $refreshTokens,
        $config = [],
    ) {
        parent::__construct($id, $module, $config);
    }

    /**
     * Deletes expired and revoked refresh tokens. Run it daily (cron, a scheduled job).
     */
    public function actionPrune(): int
    {
        $count = $this->refreshTokens->prune();
        $this->stdout("Deleted $count refresh tokens.\n");

        return ExitCode::OK;
    }
}
