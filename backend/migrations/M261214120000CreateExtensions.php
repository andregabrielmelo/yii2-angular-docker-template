<?php

declare(strict_types=1);

namespace app\migrations;

use app\core\db\Migration;

/**
 * The PostgreSQL extensions the app relies on. Development databases already have them
 * (docker/postgres/initdb), but production servers only get them here. Creating an extension
 * needs a role allowed to; on a managed database, create it once as the admin instead.
 */
final class M261214120000CreateExtensions extends Migration
{
    public function safeUp(): void
    {
        // unaccent: searches that ignore accents (ILIKE + unaccent()).
        $this->execute('CREATE EXTENSION IF NOT EXISTS unaccent');
    }

    public function safeDown(): void
    {
        $this->execute('DROP EXTENSION IF EXISTS unaccent');
    }
}
