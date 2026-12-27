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
    /** @var array<string, list<string>> messages by field name */
    public readonly array $errors;

    /**
     * @param array<string, array<string>> $errors messages by field name, as Model::getErrors() gives them
     */
    public function __construct(array $errors, ?string $message = null, ?Throwable $previous = null)
    {
        $this->errors = array_map(array_values(...), $errors);
        parent::__construct($message ?? ErrorCode::ValidationFailed->message(), 0, $previous);
    }

    public function getErrorCode(): ProblemCode
    {
        return ErrorCode::ValidationFailed;
    }
}
