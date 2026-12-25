<?php

declare(strict_types=1);

namespace app\core\log;

use Override;

/**
 * yii\log\FileTarget (@runtime/logs/app.log by default, rotated by size), with an optional
 * date prefix: `'logFile' => '@runtime/logs/openapi.log'` and `enableDatePrefix` write to
 * `@runtime/logs/20261225_openapi.log`, one file a day. The parent resolves the alias, and
 * creates the folder when it first writes.
 */
final class FileTarget extends \yii\log\FileTarget
{
    public bool $enableDatePrefix = false;

    #[Override]
    public function init(): void
    {
        parent::init();

        if ($this->enableDatePrefix) {
            $file = (string) $this->logFile;
            $this->logFile = \dirname($file) . '/' . date('Ymd') . '_' . basename($file);
        }
    }
}
