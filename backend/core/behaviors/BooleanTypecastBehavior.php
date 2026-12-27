<?php

declare(strict_types=1);

namespace app\core\behaviors;

use Override;
use yii\behaviors\AttributeTypecastBehavior;
use yii\validators\BooleanValidator;

/**
 * Typecasts only the attributes validated with a `boolean` rule, after finding and after
 * validating, so `"1"`, `1` and `true` from a request all become `true`.
 */
final class BooleanTypecastBehavior extends AttributeTypecastBehavior
{
    /** The name ActiveRecord attaches the behavior with. */
    public const string NAME = 'booleanTypecast';

    #[Override]
    public $typecastAfterFind = true;

    /**
     * @return array<string, string>
     */
    protected function detectAttributeTypes(): array
    {
        $types = [];
        foreach ($this->owner?->getValidators() ?? [] as $validator) {
            if ($validator instanceof BooleanValidator) {
                $types += array_fill_keys($validator->getAttributeNames(), self::TYPE_BOOLEAN);
            }
        }

        return $types;
    }
}
