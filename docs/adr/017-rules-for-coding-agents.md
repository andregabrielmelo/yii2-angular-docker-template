# 017. Rules for coding agents: one source, a loader per tool

Status: Accepted (2026-12-25)

## Context

People work in this repository with several AI assistants (Claude Code, Copilot, Cursor, Codex), and each reads its instructions from its own place. Rules written separately for each drift apart, and an agent that hasn't loaded the PHP conventions ([ADR 016](016-php-coding-conventions.md)) when it edits PHP falls back on habits the template rejects, like `\is_string()`, `"{$name}"`, `Yii::$app->db` or error arrays. Agents also tend to make a failing check pass by weakening the check.

## Decision

- [`AGENTS.md`](../../AGENTS.md) holds the rules, and §10 covers how agents work: follow the repository over their defaults, don't invent APIs or dependencies, fix the code instead of the checks, regenerate generated files instead of editing them, stay in scope, ask before anything hard to undo, report the real results.
- Each tool gets a thin loader: `CLAUDE.md` imports `AGENTS.md` (`@AGENTS.md`), `.github/copilot-instructions.md` points to it, and Codex reads it directly.
- The PHP checklist, condensed from [`docs/php-conventions.md`](../php-conventions.md), loads by path when an agent touches `backend/**/*.php`: `.claude/rules/backend-php.md` (Claude Code), `.cursor/rules/backend-php.mdc` (Cursor), and the Conventions section of `.github/instructions/backend.instructions.md` (Copilot). The three carry the same text.

## Consequences

- An agent gets the rules where it looks, without the user pasting them.
- The checklist exists in three copies, because each tool needs it in its own file and format. A rule that changes in `docs/php-conventions.md` or `AGENTS.md` changes in all three in the same commit (§10 says so). If they drift, `docs/php-conventions.md` wins.
- The rules only guide. `composer check`, `composer test` and CI still decide.
