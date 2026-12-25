<?php

declare(strict_types=1);

namespace app\core\log;

use Yii;
use yii\base\Exception;
use yii\helpers\FileHelper;
use yii\log\FileTarget as YiiFileTarget;

use function dirname;

/**
 * yii\log\FileTarget (@runtime/logs/app.log by default, rotated by size), with an optional
 * date prefix: `'logFile' => '@runtime/logs/error/app.log'` and `enableDatePrefix` write to
 * `@runtime/logs/error/20261225_app.log`, one file a day. The folder is created up front.
 */
final class FileTarget extends YiiFileTarget
{
    public bool $enableDatePrefix = false;

    /**
     * @throws Exception
     */
    public function init(): void
    {
        if ($this->logFile === null) {
            $this->logFile = (string) Yii::getAlias('@runtime/logs/app.log');
        } else {
            $this->logFile = (string) Yii::getAlias($this->logFile);
        }

        $logDirectory = dirname($this->logFile);

        if ($this->enableDatePrefix) {
            $filename = basename($this->logFile);
            $this->logFile = $logDirectory . '/' . date('Ymd') . '_' . $filename;
        }

        if (!is_dir($logDirectory)) {
            FileHelper::createDirectory($logDirectory);
        }

        parent::init();
    }
}
