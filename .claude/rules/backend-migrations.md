---
paths:
  - "backend/migrations/**"
  - "backend/tests/Support/Migrations/**"
---

# Migrations

- Create with `./yii migrate/create 'app\migrations\Create<Name>Table'`. Migrations are namespaced and extend `app\core\db\Migration`.
- Use its column sets (`timestampColumns()`, `blameColumns()`, `softDeleteColumns()`, `versionColumns()`, `positionColumn()`) so the core `ActiveRecord` turns on its behaviors.
- Create any PostgreSQL extension you use with `IF NOT EXISTS`: production doesn't run the init scripts.
- Never edit a migration that may have run somewhere. Write a new one, and write `safeDown()` too.
