<?php

declare(strict_types=1);

namespace app\core\db;

use Closure;
use Override;
use yii\base\InvalidConfigException;
use yii\db\ActiveQuery as YiiActiveQuery;

/**
 * The query every core ActiveRecord returns from find(), with soft-delete scopes. find() starts
 * with notDeleted(), so relations, findOne(), validators and the REST actions never see a
 * soft-deleted row unless asked:
 *
 * ```php
 * Project::find()->all();                // rows that aren't deleted
 * Project::find()->deleted()->all();     // only deleted rows
 * Project::find()->withDeleted()->all(); // every row
 * ```
 *
 * Each scope replaces the previous one. The conditions come from the model's SoftDeleteBehavior
 * (its values, or its explicit deletedCondition / notDeletedCondition); a model without soft
 * delete has no deleted rows. The API follows yii2tech/ar-softdelete's SoftDeleteQueryBehavior
 * and yii2-extensions/soft-delete's ScopedQuery.
 *
 * The scope is a condition in the ON slot (andOnCondition()): a primary query adds it to WHERE,
 * and joinWith() puts it in the JOIN's ON, so a soft-deleted related row doesn't join. Its columns
 * are qualified with the query's alias, and alias() re-qualifies them. Because of that:
 * - add your own ON conditions with andOnCondition(): onCondition() replaces the scope, and
 *   orOnCondition() would OR it;
 * - rename the table with alias(), not from();
 * - updateAll() and deleteAll() aren't scoped (they don't use the query).
 *
 * @template T of ActiveRecord|array = ActiveRecord|array<array-key, mixed>
 * @extends YiiActiveQuery<T>
 */
class ActiveQuery extends YiiActiveQuery
{
    private SoftDeleteScope $softDeleteScope = SoftDeleteScope::All;

    /** @var array<mixed>|string|null The condition the scope added to `on`, so it can be replaced. */
    private array|string|null $softDeleteCondition = null;

    /**
     * Only rows that are not soft-deleted (what find() starts with).
     *
     * @return $this
     *
     * @throws InvalidConfigException
     */
    public function notDeleted(): static
    {
        return $this->scope(SoftDeleteScope::NotDeleted);
    }

    /**
     * Only soft-deleted rows (none, on a model without soft delete).
     *
     * @return $this
     *
     * @throws InvalidConfigException
     */
    public function deleted(): static
    {
        return $this->scope(SoftDeleteScope::Deleted);
    }

    /**
     * Every row, soft-deleted or not.
     *
     * @return $this
     *
     * @throws InvalidConfigException
     */
    public function withDeleted(): static
    {
        return $this->scope(SoftDeleteScope::All);
    }

    /**
     * Also re-qualifies the soft-delete scope with the new alias.
     *
     * @param string $alias
     *
     * @return $this
     *
     * @throws InvalidConfigException
     */
    #[Override]
    public function alias($alias): static
    {
        parent::alias($alias);

        return $this->scope($this->softDeleteScope);
    }

    /**
     * Replaces the condition the previous scope added with the new scope's.
     *
     * @return $this
     *
     * @throws InvalidConfigException
     */
    private function scope(SoftDeleteScope $scope): static
    {
        if ($this->softDeleteCondition !== null) {
            $this->on = self::without($this->on, $this->softDeleteCondition);
            $this->softDeleteCondition = null;
        }
        $this->softDeleteScope = $scope;

        $condition = $this->condition($scope);
        if ($condition !== null) {
            $this->andOnCondition($condition);
            $this->softDeleteCondition = $condition;
        }

        return $this;
    }

    /**
     * The scope's condition, qualified with the query's alias; null when it keeps every row.
     *
     * @return array<mixed>|string|null
     *
     * @throws InvalidConfigException
     */
    private function condition(SoftDeleteScope $scope): array|string|null
    {
        if ($scope === SoftDeleteScope::All) {
            return null;
        }
        $modelClass = $this->modelClass;
        $behavior = is_a($modelClass, ActiveRecord::class, true) ? $modelClass::instance()->softDeleteBehavior : null;
        if ($behavior === null) {
            return $scope === SoftDeleteScope::Deleted ? '1 = 0' : null;
        }

        [, $alias] = $this->getTableNameAndAlias();
        if ($scope === SoftDeleteScope::NotDeleted) {
            $condition = $behavior->notDeletedCondition;
            $condition ??= array_map($behavior->resolve(...), $behavior->restoreAttributeValues);

            return self::qualify($condition, $alias);
        }

        $condition = $behavior->deletedCondition;
        if ($condition === null) {
            $condition = ['and'];
            foreach ($behavior->softDeleteAttributeValues as $name => $value) {
                if (!$value instanceof Closure) {
                    $condition[] = [$name => $behavior->resolve($value)];
                    continue;
                }
                // A computed value (a time) can't be matched: the row is deleted when it's set.
                if ($behavior->restoreAttributeValues[$name] !== null) {
                    throw new InvalidConfigException(sprintf(
                        '%s: "%s" is computed and restores to a value other than null, so its deleted rows can\'t be told apart. Set SoftDeleteBehavior::$deletedCondition.',
                        $modelClass,
                        $name,
                    ));
                }
                $condition[] = ['not', [$name => null]];
            }
        }

        return self::qualify($condition, $alias);
    }

    /**
     * Prefixes the columns of hash conditions, inside `and`, `or` and `not`, with the alias.
     * Other operators are taken as written.
     *
     * @param array<mixed> $condition
     *
     * @return array<mixed>
     */
    private static function qualify(array $condition, string $alias): array
    {
        $operator = $condition[0] ?? null;
        if (is_string($operator)) {
            if (!in_array(strtolower($operator), ['and', 'or', 'not'], true)) {
                return $condition;
            }

            return [$operator, ...array_map(static fn(mixed $operand): mixed => is_array($operand) ? self::qualify($operand, $alias) : $operand, array_slice($condition, 1))];
        }

        $qualified = [];
        foreach ($condition as $column => $value) {
            $qualified[is_string($column) && !str_contains($column, '.') ? "$alias.$column" : $column] = $value;
        }

        return $qualified;
    }

    /**
     * `$on` without `$condition`: either `$on` is the condition, or it's an operand of the `and`
     * chain andOnCondition() builds.
     *
     * @param array<mixed>|string $condition
     */
    private static function without(mixed $on, array|string $condition): mixed
    {
        if ($on === $condition) {
            return null;
        }
        if (!is_array($on) || ($on[0] ?? null) !== 'and') {
            return $on;
        }

        $operands = [];
        foreach (array_slice($on, 1) as $operand) {
            $operand = self::without($operand, $condition);
            if ($operand !== null) {
                $operands[] = $operand;
            }
        }

        return match (count($operands)) {
            0 => null,
            1 => $operands[0],
            default => ['and', ...$operands],
        };
    }
}
