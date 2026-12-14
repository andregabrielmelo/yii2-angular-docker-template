<?php

declare(strict_types=1);

namespace common\core\exceptions;

use Throwable;
use yii\base\Model;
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
        ?string $message = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message ?? ErrorCode::ValidationFailed->message(), 0, $previous);
    }

    public static function fromModel(Model $model, ?string $message = null): self
    {
        return new self(self::errorsOf($model), $message);
    }

    /**
     * @return array<string, list<string>>
     */
    public static function errorsOf(Model $model): array
    {
        $errors = [];
        foreach ($model->getErrors() as $field => $messages) {
            $errors[$field] = array_values(array_map(strval(...), $messages));
        }

        return $errors;
    }

    public function getErrorCode(): ProblemCode
    {
        return ErrorCode::ValidationFailed;
    }
}
