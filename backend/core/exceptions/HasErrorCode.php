<?php

declare(strict_types=1);

namespace app\core\exceptions;

/**
 * An exception that names its error code, which the problem details response carries.
 */
interface HasErrorCode
{
    public function getErrorCode(): ProblemCode;
}
