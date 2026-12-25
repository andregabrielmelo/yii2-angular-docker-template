<?php

declare(strict_types=1);

namespace app\controllers;

use Yii;
use yii\web\Controller;
use yii\web\Response;
use yii\web\ServerErrorHttpException;

/**
 * The API reference at /api/docs (Scalar), in every environment, from openapi/openapi.json: the
 * description `./yii openapi/export` writes from the attributes. In development that is the last
 * export (run `composer openapi` to see a change); the production image builds it from the code
 * it ships (docker/Dockerfile, stage `openapi`). See ADR 020.
 */
final class DocsController extends Controller
{
    /** Scalar's standalone bundle, pinned by version and hash. */
    private const string SCALAR_URL = 'https://cdn.jsdelivr.net/npm/@scalar/api-reference@1.88.0/dist/browser/standalone.js';
    private const string SCALAR_INTEGRITY = 'sha384-EqxZbpc6fWzLoOtNJjm24j61zNQ6Rx5036TDFn84mI+ScgpUOYBghjuYMGddOviy';
    private const string SPEC_URL = '/api/docs/openapi.json';

    public function actionIndex(): string
    {
        $this->response->format = Response::FORMAT_HTML;
        $specUrl = self::SPEC_URL;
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

    /**
     * @throws NotFoundHttpException when openapi/openapi.json is missing (never exported)
     */
    public function actionSpec(): string
    {
        $file = Yii::getAlias('@app/openapi/openapi.json');
        $json = is_file($file) ? file_get_contents($file) : false;
        if ($json === false) {
            // Only a checkout that never ran the export: the file is committed, and built into the image.
            Yii::warning("$file is missing: run composer openapi.", __METHOD__);

            throw new NotFoundHttpException(Yii::t('app/error', 'The item was not found.'));
        }

        $this->response->format = Response::FORMAT_RAW;
        $this->response->getHeaders()->set('Content-Type', 'application/json; charset=UTF-8');

        return $json;
    }
}
