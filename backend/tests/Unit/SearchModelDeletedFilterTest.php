<?php

declare(strict_types=1);

namespace tests\Unit;

use app\core\exceptions\ValidationException;
use Codeception\Test\Unit;
use tests\Support\App\TestItem;
use tests\Support\App\TestItemAdminSearch;
use tests\Support\App\TestItemSearch;
use tests\Support\UnitTester;

final class SearchModelDeletedFilterTest extends Unit
{
    protected UnitTester $tester;

    protected function _before(): void
    {
        foreach (['Kept', 'Gone'] as $name) {
            $item = new TestItem(['name' => $name]);
            $item->save();
            if ($name === 'Gone') {
                $item->delete();
            }
        }
    }

    public function testSoftDeletedRowsAreHiddenByDefault(): void
    {
        $this->assertSame(['Kept'], $this->names(new TestItemSearch()->search([])->getModels()));
        $this->assertSame(['Kept'], $this->names(new TestItemAdminSearch()->search([])->getModels()));
    }

    public function testAListThatOptsInCanShowThem(): void
    {
        $this->assertSame(['Gone'], $this->names(new TestItemAdminSearch()->search(['deleted' => 'only'])->getModels()));
        $this->assertSame(['Gone', 'Kept'], $this->names(new TestItemAdminSearch()->search(['deleted' => 'with'])->getModels()));
    }

    public function testOtherListsAndOtherValuesAreRejected(): void
    {
        foreach ([[new TestItemSearch(), 'only'], [new TestItemAdminSearch(), 'all']] as [$search, $value]) {
            try {
                $search->search(['deleted' => $value]);
                $this->fail("deleted={$value} should be rejected by " . $search::class);
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('deleted', $e->errors);
            }
        }
    }

    /**
     * @param array<array-key, mixed> $rows
     *
     * @return list<string>
     */
    private function names(array $rows): array
    {
        $names = array_map(static fn(mixed $row): string => $row instanceof TestItem ? $row->name : '', $rows);
        sort($names);

        return $names;
    }
}
