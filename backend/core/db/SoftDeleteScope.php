<?php

declare(strict_types=1);

namespace app\core\db;

/**
 * Which rows an ActiveQuery selects by soft-delete state: notDeleted(), deleted() or
 * withDeleted().
 *
 * @internal
 */
enum SoftDeleteScope
{
    case NotDeleted;
    case Deleted;
    case All;
}
