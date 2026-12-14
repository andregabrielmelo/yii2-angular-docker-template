<?php

declare(strict_types=1);

namespace tests\Unit;

use Codeception\Test\Unit;
use common\core\validators\ArrayValidator;
use yii\base\DynamicModel;

final class ArrayValidatorTest extends Unit
{
    public function testAcceptsArraysAndSkipsNull(): void
    {
        $this->assertTrue($this->validate(['a' => 1]));
        $this->assertTrue($this->validate([]));
        $this->assertTrue($this->validate(null));
        $this->assertFalse($this->validate('a,b'));
    }

    public function testCanRequireAList(): void
    {
        $this->assertTrue($this->validate(['a', 'b'], list: true));
        $this->assertFalse($this->validate(['a' => 1], list: true));
    }

    private function validate(mixed $value, bool $list = false): bool
    {
        $model = new DynamicModel(['tags' => $value]);
        $model->addRule(['tags'], ArrayValidator::class, ['list' => $list]);

        return $model->validate();
    }
}
