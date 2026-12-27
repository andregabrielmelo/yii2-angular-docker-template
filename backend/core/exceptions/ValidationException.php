<?php

declare(strict_types=1);

namespace app\core\exceptions;

use Throwable;
use yii\web\UnprocessableEntityHttpException;

/**
 * Invalid input: a 422 problem whose `errors` map each field to its messages, the shape the
 * frontend shows under each form field.
 */
final class ValidationException extends UnprocessableEntityHttpException implements HasErrorCode
{
    /**
     * @param array<string, list<string>> $errors messages by field name
     */
    public function __construct(
        public readonly array $errors,
        ?string               $message = null,
        ?Throwable            $previous = null,
    ) {
        parent::__construct($message ?? ErrorCode::ValidationFailed->message(), 0, $previous);
    }

    public function getErrorCode(): ProblemCode
    {
        return ErrorCode::ValidationFailed;
    }
}
