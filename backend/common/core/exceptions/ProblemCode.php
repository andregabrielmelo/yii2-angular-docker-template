<?php

declare(strict_types=1);

namespace common\core\exceptions;

use BackedEnum;

/**
 * An error code enum: its value is the problem's `code`, message() its default `detail`.
 * The core's codes are ErrorCode; a feature declares its own enum implementing this:
 *
 * ```php
 * enum AuthError: string implements ProblemCode
 * {
 *     case InvalidCredentials = 'invalid_credentials';
 *
 *     public function message(): string { return Yii::t('app/error', 'Incorrect email or password.'); }
 * }
 *
 * throw new ApiException(401, AuthError::InvalidCredentials);
 * ```
 */
interface ProblemCode extends BackedEnum
{
    /**
     * The default message, in the request's language.
     */
    public function message(): string;
}
