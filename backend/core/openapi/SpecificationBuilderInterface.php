<?php

declare(strict_types=1);

namespace app\core\openapi;

use RuntimeException;
use yii\base\InvalidConfigException;

/**
 * Builds the API's description. The console's openapi/export and openapi/check depend on this,
 * not on a library; config/common.php binds it to OpenApiSpecificationBuilder. (/api/docs serves
 * the file openapi/export writes, not a live build: ADR 020.)
 */
interface SpecificationBuilderInterface
{
    /**
     * The description as JSON, ending in a newline: the same input gives the same bytes, so the
     * committed file can be compared with it.
     *
     * @throws InvalidConfigException when the builder can't run here (a missing dependency)
     * @throws RuntimeException when the description has problems
     */
    public function json(): string;
}
