<?php

declare(strict_types=1);

namespace common\core\exceptions;

use Throwable;
use yii\web\HttpException;

/**
 * An HTTP error with an error code: `throw new ApiException(403, AuthError::EmailNotConfirmed)`.
 * The message defaults to the code's message.
 */
class ApiException extends HttpException implements HasErrorCode
{
    public function __construct(
        int $status,
        private readonly ProblemCode $errorCode,
        ?string $message = null,
        ?Throwable $previous = null,
    ) {
        parent::__construct($status, $message ?? $errorCode->message(), 0, $previous);
    }

    public function getErrorCode(): ProblemCode
    {
        return $this->errorCode;
    }
}
