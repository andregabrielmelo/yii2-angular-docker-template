<?php

declare(strict_types=1);

namespace app\core\openapi;

use app\core\log\PsrLogger;
use OpenApi\Augmenter\Docblocks;
use OpenApi\Builder;
use OpenApi\Utils\Pipeline;
use RuntimeException;
use yii\base\InvalidConfigException;

/**
 * Builds the OpenAPI description from the OpenApi\Spec attributes in controllers/, modules/,
 * core/openapi/ and core/models/ (zircote/swagger-php, a development dependency). Any warning
 * swagger-php reports fails the build, so a mistake in an attribute can't slip into the
 * committed file. What swagger-php logs goes to Yii's log under the `openapi` category
 * (@runtime/logs/openapi.log), through the PsrLogger the container injects (config/common.php).
 */
final readonly class OpenApiSpecificationBuilder implements SpecificationBuilderInterface
{
    public const string LOG_CATEGORY = 'openapi';

    public function __construct(
        private PsrLogger $logger,
    ) {}

    /**
     * The description as JSON: pretty-printed, keys in the attributes' order, ending in a newline.
     *
     * @throws InvalidConfigException when swagger-php is not installed (composer install --no-dev)
     * @throws RuntimeException when swagger-php reports a warning or the description is invalid
     */
    public function json(): string
    {
        if (!class_exists(Builder::class)) {
            throw new InvalidConfigException('zircote/swagger-php is a development dependency: run composer install without --no-dev.');
        }
        $root = dirname(__DIR__, 2);
        $known = count($this->logger->problems());
        $result = new Builder($this->logger)
            ->setVersion('3.1.0')
            // Descriptions come from the attributes only: the docblocks are written for PHP
            // readers and name internal classes.
            ->withAugmenters(static fn(Pipeline $augmenters): Pipeline => $augmenters->remove(Docblocks::class))
            ->addSource([$root . '/controllers', $root . '/modules', $root . '/core/openapi', $root . '/core/models'])
            ->build();
        $problems = array_slice($this->logger->problems(), $known);
        if ($problems !== [] || !$result->isValid()) {
            throw new RuntimeException("The OpenAPI attributes have problems:\n- " . implode("\n- ", $problems));
        }

        return $result->toJson(JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n";
    }
}
