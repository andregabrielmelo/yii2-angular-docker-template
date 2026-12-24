<?php

declare(strict_types=1);

namespace app\core\openapi;

use OpenApi\Annotations\OpenApi;
use OpenApi\Generator;
use Psr\Log\AbstractLogger;
use RuntimeException;
use Stringable;
use yii\base\InvalidConfigException;

/**
 * Builds the OpenAPI description from the attributes in api/ and common/ (zircote/swagger-php,
 * a development dependency). Any warning swagger-php reports fails the build, so a mistake in
 * an attribute can't slip into the committed file.
 */
final class SpecBuilder
{
    /**
     * The description as JSON: pretty-printed, keys in the attributes' order, ending in a newline.
     */
    public static function json(): string
    {
        if (!class_exists(Generator::class)) {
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
        $openApi = new Generator($logger)
            ->setVersion('3.1.0')
            ->generate([$root . '/controllers', $root . '/modules', $root . '/core/openapi', $root . '/domain']);
        if ($logger->problems !== [] || !$openApi instanceof OpenApi) {
            throw new RuntimeException("The OpenAPI attributes have problems:\n- " . implode("\n- ", $logger->problems));
        }

        return $openApi->toJson(JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    }
}
