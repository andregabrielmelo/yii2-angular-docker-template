<?php

declare(strict_types=1);

namespace app\core\web;

use app\core\exceptions\ValidationException;
use Error;
use Exception;

/**
 * Yii's JSON error output, plus the field errors of a ValidationException, the shape the
 * frontend shows under each form field:
 *
 * ```json
 * {"name": "Unprocessable entity", "message": "The data is invalid.", "code": 0, "status": 422,
 *  "errors": {"name": ["Name cannot be blank."]}}
 * ```
 *
 * The parent keeps hiding unexpected exceptions behind a generic 500 when YII_DEBUG is off.
 */
final class ErrorHandler extends \yii\web\ErrorHandler
{
    /**
     * @param Error|Exception $exception
     *
     * @return array<string, mixed>
     */
    protected function convertExceptionToArray($exception): array
    {
        $array = parent::convertExceptionToArray($exception);

        if ($exception instanceof ValidationException) {
            $array['errors'] = $exception->errors;
        }

        return $array;
    }
}
