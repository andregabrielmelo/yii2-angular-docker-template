<?php

declare(strict_types=1);

/**
 * The file `./yii migrate/create 'console\migrations\Create<Name>Table'` writes: a table with
 * the columns common\core\db\ActiveRecord knows (drop the ones the table shouldn't have).
 * `--fields` is not supported: write the columns in the file.
 *
 * @var string $className the migration's class name
 * @var string $namespace its namespace
 * @var string $table the table, as `{{%name}}`
 */

echo "<?php\n";
?>

declare(strict_types=1);

namespace <?= $namespace ?>;

use common\core\db\Migration;

/**
 * TODO: say what a row of <?= $table ?> is.
 */
final class <?= $className ?> extends Migration
{
    public function safeUp(): void
    {
        $this->createTable('<?= $table ?>', [
            'id' => $this->bigPrimaryKey(),
            // TODO: the table's own columns.
            ...$this->versionColumns(),
            ...$this->timestampColumns(),
            ...$this->blameColumns(),
            ...$this->softDeleteColumns(),
        ]);
    }

    public function safeDown(): void
    {
        $this->dropTable('<?= $table ?>');
    }
}
