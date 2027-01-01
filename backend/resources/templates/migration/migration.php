<?php

declare(strict_types=1);

/**
 * The file `bin/yii migrate/create` writes (config/console.php). `create_<table>_table`
 * names use createTable.php instead.
 *
 * @var string $className the migration's class name
 * @var string $namespace its namespace
 */

echo "<?php\n";
?>

declare(strict_types=1);

namespace <?= $namespace ?>;

use app\core\db\Migration;

/**
 * TODO: say what this migration changes, and why.
 */
final class <?= $className ?> extends Migration
{
    public function safeUp(): void
    {
    }

    public function safeDown(): void
    {
    }
}
