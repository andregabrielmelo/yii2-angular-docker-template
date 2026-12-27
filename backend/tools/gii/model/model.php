<?php

declare(strict_types=1);

/**
 * The model `./yii gii/model` writes (config/common.php selects it): a final class on
 * app\core\db\ActiveRecord with its rules, labels and relations, optimisticLock() and a default-0
 * rule when the table has a `version` column, behaviors() adjusted for the bookkeeping columns the table lacks, and
 * fields() listing the columns clients see, timestamps through DateHelper. Columns that look secret (passwords, tokens, keys) and `deleted_at` are left out of
 * fields(): add back what clients need, and narrow rules() to what they may set.
 *
 * @var Generator $generator
 * @var string $tableName the full table name
 * @var string $className the class name
 * @var TableSchema $tableSchema
 * @var array<string, array{type: string, name: string, comment: string|null}> $properties
 * @var array<string, string> $labels attribute labels by name
 * @var list<string> $rules validation rules, as code
 * @var array<string, array{0: string, 1: string, 2: bool}> $relations name => [code, class, multiple]
 */

use yii\db\TableSchema;
use yii\gii\generators\model\Generator;

$hidden = static fn(string $name): bool => $name === 'deleted_at' || preg_match('/password|secret|token|auth_key|api_key/i', $name) === 1;
$isDate = static fn(string $type): bool => in_array($type, ['timestamp', 'datetime'], true);
$has = static fn(string $name): bool => isset($tableSchema->columns[$name]);
// ActiveRecord's behaviors for columns the table lacks: unset, or with the missing one turned off.
$behaviorLines = [];
foreach (['timestamp' => ['created_at' => 'createdAtAttribute', 'updated_at' => 'updatedAtAttribute'], 'blameable' => ['created_by' => 'createdByAttribute', 'updated_by' => 'updatedByAttribute']] as $key => $columns) {
    $missing = array_filter($columns, static fn(string $option, string $column): bool => !$has($column), ARRAY_FILTER_USE_BOTH);
    if (count($missing) === count($columns)) {
        $behaviorLines[] = "unset(\$behaviors['$key']);";
    } elseif ($missing !== []) {
        $off = implode(', ', array_map(static fn(string $option): string => "'$option' => false", $missing));
        $behaviorLines[] = "/** @var array<string, mixed> \$$key */";
        $behaviorLines[] = "\$$key = \$behaviors['$key'];";
        $behaviorLines[] = "\$behaviors['$key'] = [$off] + \$$key;";
    }
}
$softDelete = $has('deleted_at');
if (!$softDelete) {
    $behaviorLines[] = 'unset($behaviors[SoftDeleteBehavior::NAME]);';
} elseif (!$has('updated_at') || !$has('updated_by')) {
    $touch = implode(', ', array_map(static fn(string $c): string => "'$c'", array_filter(['updated_at', 'updated_by'], $has)));
    $behaviorLines[] = "\$behaviors[SoftDeleteBehavior::NAME]['touchAttributes'] = [$touch];";
}
$hasDates = false;
foreach ($tableSchema->columns as $name => $column) {
    $hasDates = $hasDates || (!$hidden($name) && $isDate($column->type));
}

echo "<?php\n";
?>

declare(strict_types=1);

namespace <?= $generator->ns ?>;

<?php if ($relations !== []): ?>
use app\core\db\ActiveQuery;
<?php endif ?>
use <?= ltrim($generator->baseClass, '\\') ?>;
<?php if ($behaviorLines !== []): ?>
use app\core\behaviors\SoftDeleteBehavior;
<?php endif ?>
<?php if ($hasDates): ?>
use app\core\helpers\DateHelper;
<?php endif ?>
<?php if ($generator->enableI18N): ?>
use Yii;
<?php endif ?>

/**
 * TODO: say what a row of "<?= $generator->generateTableName($tableName) ?>" is.
 *
<?php foreach ($properties as $property => $data): ?>
 * @property <?= "{$data['type']} \$$property" . (($data['comment'] ?? '') !== '' ? ' ' . strtr($data['comment'], ["\n" => ' ']) : '') . "\n" ?>
<?php endforeach ?>
<?php if ($relations !== []): ?>
 *
<?php foreach ($relations as $name => $relation): ?>
 * @property-read <?= $relation[1] . ($relation[2] ? '[]' : '') . ' $' . lcfirst($name) . "\n" ?>
<?php endforeach ?>
<?php endif ?>
 */
final class <?= $className ?> extends <?= basename(str_replace('\\', '/', $generator->baseClass)) . "\n" ?>
{
    public static function tableName(): string
    {
        return '<?= $generator->generateTableName($tableName) ?>';
    }
<?php if (isset($tableSchema->columns['version'])): ?>

    /**
     * The `version` column: an update from a stale copy throws StaleObjectException (a 409).
     */
    public function optimisticLock(): string
    {
        return 'version';
    }
<?php endif ?>
<?php if ($behaviorLines !== []): ?>

    /**
     * ActiveRecord's behaviors, without those for columns this table lacks.
     *
     * @return array<int|string, mixed>
     */
    public function behaviors(): array
    {
        $behaviors = parent::behaviors();
<?php foreach ($behaviorLines as $line): ?>
        <?= $line . "\n" ?>
<?php endforeach ?>

        return $behaviors;
    }
<?php endif ?>

    /**
     * @return array<int, mixed>
     */
    public function rules(): array
    {
<?php
// A new record doesn't load the column's default, and the optimistic lock needs a number.
if (isset($tableSchema->columns['version'])) {
    $rules[] = "[['version'], 'default', 'value' => 0]";
}
?>
        return [<?= $rules === [] ? '' : ("\n            " . implode(",\n            ", $rules) . ",\n        ") ?>];
    }

    /**
     * @return array<string, string>
     */
    public function attributeLabels(): array
    {
        return [
<?php foreach ($labels as $name => $label): ?>
            <?= "'$name' => " . $generator->generateString($label) . ",\n" ?>
<?php endforeach ?>
        ];
    }

    /**
     * What clients see.
     *
     * @return array<int|string, string|callable>
     */
    public function fields(): array
    {
        return [
<?php foreach ($tableSchema->columns as $name => $column): ?>
<?php if ($hidden($name)) {
    continue;
} ?>
<?php if ($isDate($column->type)): ?>
            '<?= $name ?>' => static fn(self $model): ?string => DateHelper::datetimeToIso8601($model-><?= $name ?>),
<?php else: ?>
            '<?= $name ?>',
<?php endif ?>
<?php endforeach ?>
        ];
    }
<?php foreach ($relations as $name => $relation): ?>

    /**
     * @return ActiveQuery<<?= $relation[1] ?>>
     */
    public function get<?= $name ?>(): ActiveQuery
    {
        <?= $relation[0] . "\n" ?>
    }
<?php endforeach ?>
}
