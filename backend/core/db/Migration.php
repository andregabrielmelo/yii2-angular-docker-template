<?php

declare(strict_types=1);

namespace app\core\db;

use yii\base\NotSupportedException;
use yii\db\ColumnSchemaBuilder;
use yii\db\Migration as YiiMigration;

/**
 * Base class of the app's migrations, with the column types and sets the core ActiveRecord's
 * conventions expect (see its column table).
 */
abstract class Migration extends YiiMigration
{
    /**
     * created_at and updated_at, filled by the base ActiveRecord.
     *
     * @return array<string, ColumnSchemaBuilder>
     * @throws NotSupportedException
     */
    protected function timestampColumns(): array
    {
        return [
            'created_at' => $this->timestamptz()->notNull()->defaultExpression('now()'),
            'updated_at' => $this->timestamptz()->notNull()->defaultExpression('now()'),
        ];
    }

    /**
     * A PostgreSQL `timestamptz`: a moment in time, stored as UTC and read in the session's zone.
     * @throws NotSupportedException
     */
    protected function timestamptz(): ColumnSchemaBuilder
    {
        return $this->getDb()->getSchema()->createColumnSchemaBuilder('timestamptz');
    }

    /**
     * created_by and updated_by: who made and last changed the row (null when not a user).
     *
     * @return array<string, ColumnSchemaBuilder>
     */
    protected function blameColumns(): array
    {
        return [
            'created_by' => $this->bigInteger()->null(),
            'updated_by' => $this->bigInteger()->null(),
        ];
    }

    /**
     * deleted_at: soft delete.
     *
     * @return array<string, ColumnSchemaBuilder>
     * @throws NotSupportedException
     */
    protected function softDeleteColumns(): array
    {
        return ['deleted_at' => $this->timestamptz()->null()];
    }

    /**
     * position: a row's place in its group, kept by PositionBehavior (null while soft-deleted).
     */
    protected function positionColumn(): ColumnSchemaBuilder
    {
        return $this->integer()->null();
    }

    /**
     * A unique (group columns..., position) constraint, checked when the transaction commits:
     * PositionBehavior shifts rows one statement at a time, so positions can repeat in between.
     * Group columns should be NOT NULL (two NULLs are never equal to a unique constraint).
     *
     * @param list<string> $groupColumns
     * @throws NotSupportedException
     */
    protected function addPositionConstraint(string $table, array $groupColumns, string $column = 'position'): void
    {
        $db = $this->getDb();
        $columns = array_map($db->quoteColumnName(...), [...$groupColumns, $column]);
        $name = $db->getSchema()->getRawTableName($table) . '_' . $column . '_key';
        $this->execute(sprintf(
            'ALTER TABLE %s ADD CONSTRAINT %s UNIQUE (%s) DEFERRABLE INITIALLY DEFERRED',
            $db->quoteTableName($table),
            $db->quoteColumnName($name),
            implode(', ', $columns),
        ));
    }

    /**
     * version: optimistic locking.
     *
     * @return array<string, ColumnSchemaBuilder>
     */
    protected function versionColumns(): array
    {
        return ['version' => $this->integer()->notNull()->defaultValue(0)];
    }
}
