<?php

declare(strict_types=1);

namespace app\core\openapi;

use OpenApi\Augmenter\Docblocks;
use OpenApi\Builder;
use OpenApi\Utils\Pipeline;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;
use yii\base\InvalidConfigException;

/**
 * Builds the OpenAPI description from the OpenApi\Spec attributes in controllers/, modules/,
 * core/openapi/ and domain/ (zircote/swagger-php, a development dependency). Any warning
 * swagger-php reports fails the build, so a mistake in an attribute can't slip into the
 * committed file.
 */
final class SpecBuilder
{
    /**
     * The description as JSON: pretty-printed, keys in the attributes' order, ending in a newline.
     */
    public static function json(): string
    {
        if (!class_exists(Builder::class)) {
            throw new InvalidConfigException('zircote/swagger-php is a development dependency: run composer install without --no-dev.');
        }
        $root = \dirname(__DIR__, 2);
        $logger = new class extends AbstractLogger {
            /** @var list<string> */
            public array $problems = [];

            /**
             * @param array<array-key, mixed> $context
             */
            public function log($level, string|Stringable $message, array $context = []): void
            {
                if (\in_array($level, ['emergency', 'alert', 'critical', 'error', 'warning'], true)) {
                    $this->problems[] = (string) $message;
                }
            }
        };
        $result = new Builder($logger)
            ->setVersion('3.1.0')
            // Descriptions come from the attributes only: the docblocks are written for PHP
            // readers and name internal classes.
            ->withAugmenters(static fn(Pipeline $augmenters): Pipeline => $augmenters->remove(Docblocks::class))
            ->addSource([$root . '/controllers', $root . '/modules', $root . '/core/openapi', $root . '/domain'])
            ->build();
        if ($logger->problems !== [] || !$result->isValid()) {
            throw new RuntimeException("The OpenAPI attributes have problems:\n- " . implode("\n- ", $logger->problems));
        }

        return $result->toJson(JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    }
}
