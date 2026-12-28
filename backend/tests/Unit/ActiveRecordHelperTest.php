<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\helpers\ActiveRecordHelper;
use app\core\models\User;
use tests\Support\App\TestItem;
use tests\Support\App\TestTag;
use tests\Support\TestCase;

final class ActiveRecordHelperTest extends TestCase
{
    public function testFieldNamesListPlainAndKeyedFields(): void
    {
        $this->assertSame(
            ['id', 'name', 'active', 'version', 'created_at', 'updated_at', 'created_by', 'updated_by', 'deleted_at'],
            ActiveRecordHelper::fieldNames(TestItem::class),
        );
    }

    public function testFieldNamesOfYiisDefaultFieldsAreEveryColumn(): void
    {
        $this->assertSame(['id', 'item_id', 'label'], ActiveRecordHelper::fieldNames(TestTag::class));
    }

    public function testExpandNamesListTheExtraFields(): void
    {
        $this->assertSame(['tags'], ActiveRecordHelper::expandNames(TestItem::class));
        $this->assertSame(['roles', 'permissions'], ActiveRecordHelper::expandNames(User::class));
        $this->assertSame([], ActiveRecordHelper::expandNames(TestTag::class));
    }
}
