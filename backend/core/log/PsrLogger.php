<?php

declare(strict_types=1);

namespace app\core\log;

use Psr\Log\AbstractLogger;
use Psr\Log\LogLevel;
use Stringable;
use Yii;
use yii\log\Logger;

use function is_scalar;
use function is_string;

/**
 * A PSR-3 logger for libraries that take one (swagger-php, ...): each message goes to Yii's
 * log under $category, so the log targets in config/common.php route it like any other.
 * `{key}` placeholders are replaced from the context, as PSR-3 describes.
 *
 * It also keeps the messages at warning level or above that it logged, for a caller that
 * fails on them (SpecBuilder).
 */
final class PsrLogger extends AbstractLogger
{
    private const array LEVELS = [
        LogLevel::EMERGENCY => Logger::LEVEL_ERROR,
        LogLevel::ALERT => Logger::LEVEL_ERROR,
        LogLevel::CRITICAL => Logger::LEVEL_ERROR,
        LogLevel::ERROR => Logger::LEVEL_ERROR,
        LogLevel::WARNING => Logger::LEVEL_WARNING,
        LogLevel::NOTICE => Logger::LEVEL_INFO,
        LogLevel::INFO => Logger::LEVEL_INFO,
        LogLevel::DEBUG => Logger::LEVEL_TRACE,
    ];

    /** @var list<string> */
    private array $problems = [];

    public function __construct(
        public readonly string $category = 'application',
    ) {}

    /**
     * @param array<array-key, mixed> $context
     */
    public function log($level, string|Stringable $message, array $context = []): void
    {
        $yiiLevel = is_string($level) ? (self::LEVELS[$level] ?? Logger::LEVEL_INFO) : Logger::LEVEL_INFO;
        $text = self::interpolate((string) $message, $context);
        if ($yiiLevel <= Logger::LEVEL_WARNING) {
            $this->problems[] = $text;
        }
        Yii::getLogger()->log($text, $yiiLevel, $this->category);
    }

    /**
     * The messages at warning level or above logged so far.
     *
     * @return list<string>
     */
    public function problems(): array
    {
        return $this->problems;
    }

    /**
     * @param array<array-key, mixed> $context
     */
    private static function interpolate(string $message, array $context): string
    {
        $replace = [];
        foreach ($context as $key => $value) {
            if (is_scalar($value) || $value instanceof Stringable) {
                $replace['{' . $key . '}'] = (string) $value;
            }
        }

        return strtr($message, $replace);
    }
}
