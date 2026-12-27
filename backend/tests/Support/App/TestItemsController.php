<?php

declare(strict_types=1);

namespace tests\Support\App;

use app\core\rest\ActiveController;
use Override;

/**
 * @extends ActiveController<TestItem>
 */
final class TestItemsController extends ActiveController
{
    #[Override]
    public string $modelClass = TestItem::class;
    #[Override]
    public ?string $searchModelClass = TestItemSearch::class;
    #[Override]
    public ?string $resource = 'test-items';
    #[Override]
    public bool $cloneable = true;
}
