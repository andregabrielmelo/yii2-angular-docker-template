<?php

declare(strict_types=1);

namespace common\core\db;

use yii\db\ColumnSchemaBuilder;

/**
 * Base class of the app's migrations, with the column types and sets the core ActiveRecord's
 * conventions expect (see its column table).
 */
abstract class Migration extends \yii\db\Migration
{
    /**
     * A PostgreSQL `timestamptz`: a moment in time, stored as UTC and read in the session's zone.
     */
    protected function timestamptz(): ColumnSchemaBuilder
    {
        return $this->getDb()->getSchema()->createColumnSchemaBuilder('timestamptz');
    }

    /**
     * created_at and updated_at, filled by the base ActiveRecord.
     *
     * @return array<string, ColumnSchemaBuilder>
     */
    protected function timestampColumns(): array
    {
        return [
            ActiveRecord::CREATED_AT => $this->timestamptz()->notNull()->defaultExpression('now()'),
            ActiveRecord::UPDATED_AT => $this->timestamptz()->notNull()->defaultExpression('now()'),
        ];
    }

    /**
     * created_by and updated_by: who made and last changed the row (null when not a user).
     *
     * @return array<string, ColumnSchemaBuilder>
     */
    protected function blameColumns(): array
    {
        return [
            ActiveRecord::CREATED_BY => $this->bigInteger()->null(),
            ActiveRecord::UPDATED_BY => $this->bigInteger()->null(),
        ];
    }

    /**
     * deleted_at: soft delete.
     *
     * @return array<string, ColumnSchemaBuilder>
     */
    protected function softDeleteColumns(): array
    {
        return [ActiveRecord::DELETED_AT => $this->timestamptz()->null()];
    }

    /**
     * version: optimistic locking.
     *
     * @return array<string, ColumnSchemaBuilder>
     */
    protected function versionColumns(): array
    {
        return [ActiveRecord::VERSION => $this->integer()->notNull()->defaultValue(0)];
    }
}
