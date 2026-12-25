<?php

declare(strict_types=1);

namespace app\core\log;

use app\core\components\RequestId;
use DateTimeImmutable;
use DateTimeZone;
use Override;
use Throwable;
use Yii;
use yii\log\Logger;
use yii\log\Target;

use function is_string;
use function sprintf;

/**
 * Writes each log message as one JSON line to a stream (stderr by default), where Docker
 * collects it. Every line carries the request id, so a request's lines can be found together.
 *
 * ```json
 * {"time":"2026-12-14T13:54:19.123+00:00","level":"error","category":"yii\\db\\Exception",
 *  "message":"SQLSTATE[08006] ...","requestId":"4f6c…","exception":{"class":"…","file":"…","trace":[…]}}
 * ```
 *
 * Context variables (Target::$logVars) are off by default: $_SERVER holds the environment,
 * secrets included.
 */
final class JsonStreamTarget extends Target
{
    public string $stream = 'php://stderr';

    /** @var list<string> */
    #[Override]
    public $logVars = [];

    public function export(): void
    {
        $lines = '';
        /** @var array{0: mixed, 1: int, 2: string, 3: float, 4?: list<array{file?: string, line?: int}>} $message */
        foreach ($this->messages as $message) {
            $lines .= $this->formatMessage($message) . "\n";
        }
        $handle = fopen($this->stream, 'ab');
        if ($handle === false) {
            return;
        }
        fwrite($handle, $lines);
        fclose($handle);
    }

    /**
     * @param array{0: mixed, 1: int, 2: string, 3: float, 4?: list<array{file?: string, line?: int}>} $message
     */
    public function formatMessage($message): string
    {
        [$content, $level, $category, $timestamp] = $message;

        $entry = [
            'time' => self::time($timestamp),
            'level' => Logger::getLevelName($level),
            'category' => $category,
            'requestId' => $this->requestId(),
        ];

        if ($content instanceof Throwable) {
            $entry['message'] = $content->getMessage();
            $entry['exception'] = [
                'class' => $content::class,
                'file' => $content->getFile() . ':' . $content->getLine(),
                'trace' => explode("\n", $content->getTraceAsString()),
            ];
        } elseif (is_string($content)) {
            $entry['message'] = $content;
        } else {
            $entry['context'] = $content;
        }

        // Where it was logged from: for errors and warnings only, not for every request line.
        if ($level <= Logger::LEVEL_WARNING && isset($message[4]) && $message[4] !== []) {
            $entry['trace'] = array_map(
                static fn(array $frame): string => ($frame['file'] ?? '?') . ':' . ($frame['line'] ?? '?'),
                $message[4],
            );
        }

        return json_encode(
            $entry,
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR,
        ) ?: '{}';
    }

    private function requestId(): ?string
    {
        if (Yii::$app === null || !Yii::$app->has('requestId')) {
            return null;
        }
        $component = Yii::$app->get('requestId');

        return $component instanceof RequestId ? $component->getId() : null;
    }

    private static function time(float $timestamp): ?string
    {
        $time = DateTimeImmutable::createFromFormat('U.u', sprintf('%.6F', $timestamp));

        return $time === false ? null : $time->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s.vP');
    }
}
