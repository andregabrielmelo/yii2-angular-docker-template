# 004. PostgreSQL

Status: Accepted (2026-12-26)

## Context

Yii supports several databases. The template needs one to test against and to ship with.

## Decision

PostgreSQL, pinned to a major version (18) in both Compose files. The app uses what it offers where it pays: `timestamptz` columns, partial unique indexes (an email is unique among users that aren't deleted), `jsonb` for documents (the audit log's old and new values), deferred unique constraints (`Migration::addPositionConstraint()`), advisory locks (`PositionBehavior`), and `ILIKE` so searches ignore case (`SearchModel`'s `q`). The migrations also create the `unaccent` extension, for a search that should ignore accents. Migrations prefer the query builder and fall back to SQL for those features.

## Consequences

- Tests run against PostgreSQL itself, on their own database (`DB_TEST_DSN`), in a transaction per test, never an in-memory substitute.
- Migrations create the extensions they use (`IF NOT EXISTS`); the development init scripts don't run on production servers.
- A new PostgreSQL major is a dump and restore, so Dependabot never proposes one.
