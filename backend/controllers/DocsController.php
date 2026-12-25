<?php

declare(strict_types=1);

namespace app\controllers;

use app\core\openapi\SpecificationBuilderInterface;
use yii\helpers\Html;
use yii\web\Controller;
use yii\web\NotFoundHttpException;
use yii\web\Response;

/**
 * Development only: the API reference at /api/docs (Scalar), from the OpenAPI description
 * built live from the attributes, so it shows the code as it is now (the committed
 * openapi/openapi.json is what `./yii openapi/export` last wrote).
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

    public function beforeAction($action): bool
    {
        if (!YII_ENV_DEV) {
            throw new NotFoundHttpException();
        }

        return parent::beforeAction($action);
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
              <script id="api-reference" data-url="$specUrl"></script>
              <script src="$scalarUrl" integrity="$integrity" crossorigin="anonymous"></script>
            </body>
            </html>
            HTML;
    }

    public function actionSpec(): string
    {
        $this->response->format = Response::FORMAT_RAW;
        $this->response->getHeaders()->set('Content-Type', 'application/json; charset=UTF-8');

        return $this->specificationBuilder->json();
    }
}
