<?php

declare(strict_types=1);

namespace app\core\exceptions;

use BackedEnum;

/**
 * An error code enum: its value is the problem's `code`, message() its default `detail`.
 * The codes are ErrorCode's. Most errors need none: they throw Yii's HTTP exceptions
 * (ForbiddenHttpException...), and the code comes from the status (forbidden). An exception
 * implementing HasErrorCode gives its own, only when a client must tell two errors with the
 * same status apart (ADR 019), as EmailNotConfirmedException does.
 */
interface ProblemCode extends BackedEnum
{
    /**
     * The default message, in the request's language.
     */
    public function message(): string;
}
