<?php

declare(strict_types=1);

namespace tests\Support\App;

use app\core\base\SearchModel;
use Override;

/**
 * A list of test items that may include soft-deleted ones (`deleted=only|with`).
 *
 * @extends SearchModel<TestItem>
 */
final class TestItemAdminSearch extends SearchModel
{
    #[Override]
    protected bool $deletedFilter = true;

    public function modelClass(): string
    {
        return TestItem::class;
    }
}
