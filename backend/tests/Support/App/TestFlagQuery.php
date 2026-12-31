<?php

declare(strict_types=1);

namespace tests\Support\App;

use app\core\behaviors\SoftDeleteQueryBehavior;
use Override;
use yii\db\ActiveQuery;

/**
 * TestFlag::find()'s query, with SoftDeleteQueryBehavior's scopes.
 *
 * @template T of TestFlag = TestFlag
 * @extends ActiveQuery<T>
 *
 * @method $this notDeleted()
 * @method $this deleted()
 */
final class TestFlagQuery extends ActiveQuery
{
    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function behaviors(): array
    {
        return [SoftDeleteQueryBehavior::NAME => SoftDeleteQueryBehavior::class];
    }
}
