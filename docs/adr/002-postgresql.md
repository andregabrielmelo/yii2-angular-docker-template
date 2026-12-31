# 002. PostgreSQL

Status: Accepted (2026-12-26)

## Context

Yii supports several databases. The template needs one to ship with and to test against.

## Decision

PostgreSQL, pinned to major 18 in both Compose files. The app uses its features where they pay off:

- `timestamptz` columns;
- `jsonb` for the audit log's values;
- deferred unique constraints and advisory locks, for positions (`Migration::addPositionConstraint()`, `PositionBehavior`);
- `ILIKE` and the `unaccent` extension, so list searches ignore case and accents (`SearchModel::textMatches()`). A migration creates the extension (`IF NOT EXISTS`), since production servers don't run the init scripts.

Migrations use the query builder and fall back to SQL for these.

## Consequences

- Tests run against PostgreSQL itself, on their own database (`DB_TEST_DSN`), in a transaction per test, never an in-memory substitute.
- Migrations create the extensions they use (`IF NOT EXISTS`), since production servers don't run the development init scripts.
- A new major version means a dump and restore, so Dependabot never proposes one.
