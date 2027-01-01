---
paths:
  - "backend/**/*.php"
---

# Backend PHP

Only what no tool checks. The hook runs `cs:fix` on each file you edit, and `composer check` covers the rest. The full rules are in `docs/php-conventions.md`.

- Request data never goes straight into `findOne()`, `findAll()` or `where()`: `findOne((int) $id)` or `['id' => $id]`.
- Conditions use hash or operator format, or a string with bound `params`. Never put a value into SQL text, and never take a column name from the request without an allowlist (`SearchModel` does it).
- Lists eager-load their relations (`with()`, `joinWith()`). Use `exists()` to check for a row. Writes to more than one row or table go in `$db->transaction(...)`. Check what `save()` returns.
- `fields()` never returns hashes, tokens or keys. `rules()` cover only what a client may set.
- A service takes its components and settings in its constructor, and callers inject its interface (ADR 006). `core/` and `domain/` never touch `request`, `response` or the signed-in `user`, and `core/` never names a domain class.
- Errors are Yii's HTTP exceptions, `ValidationException`, Yii's `StaleObjectException` or SPL's exceptions, never a bare `Exception` or an error array. Client text goes through `Yii::t()` with its pt-BR entry.
- Before using a Yii method or option, check `vendor/yiisoft/yii2` or `backend/src/core`, and the Yii 2 guide or API reference (`docs/references.md`), not memory.
- Done: `docker compose exec api composer check` and `composer test`. Report their real output.
