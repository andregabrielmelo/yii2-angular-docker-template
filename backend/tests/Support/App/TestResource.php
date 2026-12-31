<?php

declare(strict_types=1);

namespace tests\Support\App;

/**
 * The test endpoints' resources, kept out of app\domain\users\enums\Resource. Their permissions aren't
 * Permission cases either: tests grant them with signInWith().
 */
enum TestResource: string
{
    case TestItems = 'test-items';
    case TestFlags = 'test-flags';
}
