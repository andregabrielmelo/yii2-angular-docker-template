<?php

declare(strict_types=1);

/**
 * The file `./yii migrate/create` writes (console/config/main.php). `create_<table>_table`
 * names use createTable.php instead.
 *
 * @var string $className the migration's class name
 * @var string $namespace its namespace
 */

echo "<?php\n";
?>

declare(strict_types=1);

namespace <?= $namespace ?>;

use common\core\db\Migration;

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
