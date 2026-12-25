<?php

declare(strict_types=1);

namespace app\commands;

use app\core\openapi\SpecBuilder;
use Yii;
use yii\console\Controller;
use yii\console\ExitCode;

use function dirname;

/**
 * The OpenAPI description (backend/openapi/openapi.json), built from the attributes on the
 * API's controllers and models.
 */
final class OpenapiController extends Controller
{
    public function __construct(
        $id,
        $module,
        private readonly SpecBuilder $specBuilder,
        $config = [],
    ) {
        parent::__construct($id, $module, $config);
    }

    /**
     * Writes backend/openapi/openapi.json. Run it after changing an endpoint, and commit the file.
     */
    public function actionExport(): int
    {
        $file = $this->file();
        if (!is_dir(dirname($file))) {
            mkdir(dirname($file), 0o775, true);
        }
        file_put_contents($file, $this->specBuilder->json());
        $this->stdout("Wrote {$file}\n");

        return ExitCode::OK;
    }

    /**
     * Fails when backend/openapi/openapi.json is not what the attributes describe (CI runs it).
     */
    public function actionCheck(): int
    {
        $file = $this->file();
        $current = is_file($file) ? file_get_contents($file) : '';
        if ($current !== $this->specBuilder->json()) {
            $this->stderr("openapi/openapi.json is out of date: run ./yii openapi/export and commit it.\n");

            return ExitCode::DATAERR;
        }
        $this->stdout("openapi/openapi.json is up to date.\n");

        return ExitCode::OK;
    }

    private function file(): string
    {
        return Yii::getAlias('@app/openapi/openapi.json');
    }
}
