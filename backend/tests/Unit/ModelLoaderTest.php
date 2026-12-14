<?php

declare(strict_types=1);

namespace tests\Unit;

use Codeception\Test\Unit;
use common\core\helpers\ModelLoader;
use tests\Support\App\TestItem;
use tests\Support\App\TestTag;
use yii\web\BadRequestHttpException;

final class ModelLoaderTest extends Unit
{
    public function testLoadsAListWithItsChildren(): void
    {
        $data = ['items' => [
            ['name' => 'Cesta 1', 'tags' => [['label' => 'a'], ['label' => 'b']]],
            ['name' => 'Cesta 2'],
        ]];

        $items = ModelLoader::listFromArray($data, TestItem::class, 'items', ['tags' => TestTag::class]);

        $this->assertNotNull($items);
        $this->assertSame(['Cesta 1', 'Cesta 2'], array_map(static fn(TestItem $item): string => $item->name, $items));
        $this->assertTrue($items[0]->isRelationPopulated('tags'));
        $this->assertSame(['a', 'b'], array_map(static fn(TestTag $tag): string => $tag->label, $items[0]->tags));
        $this->assertFalse($items[1]->isRelationPopulated('tags'));
    }

    public function testAnAbsentKeyIsNull(): void
    {
        $this->assertNull(ModelLoader::listFromArray([], TestItem::class, 'items'));
        $this->assertNull(ModelLoader::fromArray(['item' => null], TestItem::class, 'item'));
    }

    public function testLoadsAnObject(): void
    {
        $item = ModelLoader::fromArray(['item' => ['name' => 'Solo']], TestItem::class, 'item');

        $this->assertSame('Solo', $item?->name);
    }

    public function testAWrongShapeIsABadRequest(): void
    {
        $this->expectException(BadRequestHttpException::class);
        ModelLoader::listFromArray(['items' => ['name' => 'not a list']], TestItem::class, 'items');
    }
}
