<?php

declare(strict_types=1);

namespace app\controllers;

use app\core\openapi\SpecificationBuilderInterface;
use yii\helpers\Html;
use yii\web\Controller;
use yii\web\Response;
use yii\web\ServerErrorHttpException;

/**
 * The API reference at /api/docs (Scalar). In development its OpenAPI description is built live
 * from the attributes, so it shows the code as it is now; elsewhere it is the committed
 * openapi/openapi.json (what `./yii openapi/export` last wrote, which `composer check` keeps
 * current), since swagger-php is a development dependency.
 */
final class DocsController extends Controller
{
    /** Scalar's standalone bundle, pinned by version and hash. */
    private const string SCALAR_URL = 'https://cdn.jsdelivr.net/npm/@scalar/api-reference@1.88.0/dist/browser/standalone.js';
    private const string SCALAR_INTEGRITY = 'sha384-EqxZbpc6fWzLoOtNJjm24j61zNQ6Rx5036TDFn84mI+ScgpUOYBghjuYMGddOviy';

    public function __construct(
        $id,
        $module,
        private readonly SpecificationBuilderInterface $specificationBuilder,
        $config = [],
    ) {
        parent::__construct($id, $module, $config);
    }

    public function actionIndex(): string
    {
        $this->response->format = Response::FORMAT_HTML;
        $specUrl = Html::encode('/api/docs/openapi.json');
        $scalarUrl = self::SCALAR_URL;
        $integrity = self::SCALAR_INTEGRITY;

        return <<<HTML
            <!doctype html>
            <html lang="en">
            <head>
              <meta charset="utf-8">
              <meta name="viewport" content="width=device-width, initial-scale=1">
              <title>API reference</title>
            </head>
            <body>
              <script id="api-reference" data-url="$specUrl" data-configuration='{"withDefaultFonts":false}'></script>
              <script src="$scalarUrl" integrity="$integrity" crossorigin="anonymous"></script>
            </body>
            </html>
            HTML;
    }

    public function actionSpec(): string
    {
        $this->response->format = Response::FORMAT_RAW;
        $this->response->getHeaders()->set('Content-Type', 'application/json; charset=UTF-8');

        if (YII_ENV_DEV) {
            return $this->specificationBuilder->json();
        }
        $file = __DIR__ . '/../openapi/openapi.json';
        $json = is_file($file) ? file_get_contents($file) : false;

        return $json !== false ? $json : throw new ServerErrorHttpException('openapi/openapi.json is missing.');
    }
}
