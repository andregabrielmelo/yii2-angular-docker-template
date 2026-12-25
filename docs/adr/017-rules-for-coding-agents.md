# 017. Rules for coding agents: one source, short path-scoped rules, a fixer hook

Status: Accepted (2026-12-25)

## Context

People work here with several AI assistants (Claude Code, Copilot, Cursor, Codex), and each reads instructions from its own place. Agents that haven't loaded the PHP conventions ([ADR 016](016-php-coding-conventions.md)) fall back on habits the template rejects. But always-loaded instructions cost context on every task and are followed less well as they grow: Claude Code's docs suggest under 200 lines per `CLAUDE.md`, and only what the agent can't work out from the code. Rules copied into each tool's file drift apart.

## Decision

- **One source.** [`docs/php-conventions.md`](../php-conventions.md) is the only full set of PHP and Yii rules, for people and agents. [`AGENTS.md`](../../AGENTS.md) holds the repository's rules and, in §10, how agents work (follow the repository, don't invent APIs, fix the code and not the checks, stay in scope, report real results). It doesn't repeat what the tools enforce.
- **Always loaded, and short.** `CLAUDE.md` imports `AGENTS.md` (Claude Code reads `AGENTS.md` only through an import when a `CLAUDE.md` exists). Together they stay under 200 lines.
- **Short rules by path.** `.claude/rules/` has a few files with `paths:` frontmatter, holding only what no tool checks: `backend-php.md` (query safety, transactions, `fields()`, exceptions, components) and `backend-migrations.md`. Claude Code loads one when it reads or edits a matching file.
- **Pointers for the other tools.** `.cursor/rules/backend-php.mdc`, `.github/copilot-instructions.md` and the Conventions section of `.github/instructions/backend.instructions.md` point to the files above instead of copying them.
- **A hook instead of style prose.** `.claude/settings.json` runs `.claude/hooks/php-cs-fix.sh` after each `Edit`, `MultiEdit` or `Write`. On a `backend/**/*.php` file it runs PHP-CS-Fixer in the `api` container. The hook does nothing when Docker or the container isn't running. It also does nothing when the container mounts another checkout: a git worktree shares the main checkout's Compose project name.

## Consequences

- Style needs no instructions: the hook fixes it as Claude writes, and `composer check` catches what's left (and what other tools write).
- An agent working on the frontend doesn't carry the backend's database rules.
- A path-scoped rule doesn't load while the agent is still planning, nor when it edits through a shell command (`sed -i`), so `AGENTS.md` keeps a one-line summary of the most important ones.
- Cursor and Copilot get pointers, not the text. If they turn out not to follow them, the fix is to generate their files from `.claude/rules/` and check for drift in CI, not to copy by hand.
- The hook needs Docker and the running stack. Without them it's a no-op, so `composer cs:fix` stays in the "done" checks.
