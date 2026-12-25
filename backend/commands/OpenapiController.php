<?php

declare(strict_types=1);

namespace app\commands;

use app\core\openapi\SpecificationBuilderInterface;
use RuntimeException;
use Yii;
use yii\base\InvalidConfigException;
use yii\console\Controller;
use yii\console\ExitCode;

/**
 * The OpenAPI description (backend/openapi/openapi.json), built from the attributes on the
 * API's controllers and models.
 *
 * @property-read string $openApiFile
 */
final class OpenapiController extends Controller
{
    public function __construct(
        $id,
        $module,
        private readonly SpecificationBuilderInterface $specificationBuilder,
        $config = [],
    ) {
        parent::__construct($id, $module, $config);
    }

    /**
     * Writes backend/openapi/openapi.json. Run it after changing an endpoint, and commit the file.
     *
     * @throws InvalidConfigException when swagger-php is not installed
     * @throws RuntimeException when the attributes have problems, or the file can't be written
     */
    public function actionExport(): int
    {
        $directory = dirname($this->openApiFile);
        if (!is_dir($directory) && !mkdir($directory, 0o775, true) && !is_dir($directory)) {
            throw new RuntimeException("Unable to create the directory $directory.");
        }

        if (file_put_contents($this->openApiFile, $this->specificationBuilder->json()) === false) {
            throw new RuntimeException("Unable to write $this->openApiFile.");
        }

        $this->stdout("Wrote $this->openApiFile\n");

        return ExitCode::OK;
    }

    /**
     * Fails when backend/openapi/openapi.json is missing or is not what the attributes describe
     * (`composer check` runs it, so CI does too).
     *
     * @throws InvalidConfigException when swagger-php is not installed
     * @throws RuntimeException when the attributes have problems
     */
    public function actionCheck(): int
    {
        if (!is_file($this->openApiFile)) {
            $this->stderr("openapi/openapi.json is missing: run ./yii openapi/export and commit it.\n");

            return ExitCode::DATAERR;
        }

        if (file_get_contents($this->openApiFile) !== $this->specificationBuilder->json()) {
            $this->stderr("openapi/openapi.json is out of date: run ./yii openapi/export and commit it.\n");

            return ExitCode::DATAERR;
        }

        $this->stdout("openapi/openapi.json is up to date.\n");

        return ExitCode::OK;
    }

    private function getOpenApiFile(): string
    {
        return Yii::getAlias('@app/openapi/openapi.json');
    }
}
