<?php

declare(strict_types=1);

/**
 * The model `./yii gii/model` writes (config/common.php selects it): a final class on
 * app\core\db\ActiveRecord with its rules, labels and relations, optimisticLock() when the table
 * has a `version` column, and fields() listing the columns clients see, timestamps through
 * DateHelper. Columns that look secret (passwords, tokens, keys) and `deleted_at` are left out of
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

use app\core\db\ActiveRecord;
use yii\db\TableSchema;
use yii\gii\generators\model\Generator;

$hidden = static fn(string $name): bool => $name === ActiveRecord::DELETED_AT || preg_match('/password|secret|token|auth_key|api_key/i', $name) === 1;
$isDate = static fn(string $type): bool => in_array($type, ['timestamp', 'datetime'], true);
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
<?php if (isset($tableSchema->columns[ActiveRecord::VERSION])): ?>

    /**
     * The `<?= ActiveRecord::VERSION ?>` column: an update from a stale copy throws StaleObjectException (a 409).
     */
    public function optimisticLock(): string
    {
        return '<?= ActiveRecord::VERSION ?>';
    }
<?php endif ?>

    /**
     * @return array<int, mixed>
     */
    public function rules(): array
    {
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
