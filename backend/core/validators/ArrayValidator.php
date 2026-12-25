<?php

declare(strict_types=1);

namespace app\core\validators;

use Yii;
use yii\validators\Validator;

use function is_array;

/**
 * Checks that a value is an array (a JSON list or object). Null is skipped; an empty array is
 * valid. Use `'list' => true` to require a list (["a", "b"], not {"a": 1}).
 *
 * ```php
 * [['tags'], ArrayValidator::class, 'list' => true],
 * ```
 */
final class ArrayValidator extends Validator
{
    public bool $list = false;

    public function init(): void
    {
        parent::init();
        $this->message ??= $this->list
            ? Yii::t('app/error', '{attribute} must be a list.')
            : Yii::t('app/error', '{attribute} must be an object or a list.');
        $this->isEmpty ??= static fn(mixed $value): bool => $value === null;
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}|null
     */
    protected function validateValue($value): ?array
    {
        if (is_array($value) && (!$this->list || array_is_list($value))) {
            return null;
        }

        return [(string) $this->message, []];
    }
}
