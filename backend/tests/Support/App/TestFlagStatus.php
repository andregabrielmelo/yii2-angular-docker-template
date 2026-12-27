<?php

declare(strict_types=1);

namespace tests\Support\App;

/**
 * Values of test_flag.status, for soft delete through a backed enum.
 */
enum TestFlagStatus: string
{
    case Active = 'active';
    case Deleted = 'deleted';
}
