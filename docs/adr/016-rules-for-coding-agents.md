# 016. Rules for coding agents: one source, short path-scoped rules, a fixer hook

Status: Accepted (2026-12-26)

## Context

People work here with several AI assistants (Claude Code, Copilot, Cursor, Codex), and each reads instructions from its own place. Agents that haven't loaded the PHP conventions fall back on habits the template rejects. But always-loaded instructions cost context on every task and are followed less well as they grow, and rules copied into each tool's file drift apart.

## Decision

- **One source.** [`docs/php-conventions.md`](../php-conventions.md) is the only full set of PHP and Yii rules. [`AGENTS.md`](../../AGENTS.md) holds the repository's rules and, in §10, how agents work. It doesn't repeat what the tools enforce.
- **Always loaded, and short.** `CLAUDE.md` imports `AGENTS.md`; together they stay under about 200 lines.
- **Short rules by path.** `.claude/rules/` holds a few files with `paths:` frontmatter, with only what no tool checks (`backend-php.md`, `backend-migrations.md`).
- **Pointers for the other tools.** `.cursor/rules/`, `.github/copilot-instructions.md` and `.github/instructions/` point to the files above instead of copying them.
- **A hook instead of style prose.** `.claude/settings.json` runs PHP-CS-Fixer in the `api` container on each PHP file Claude edits. It does nothing when Docker or the container isn't running, or when the container mounts another checkout.

## Consequences

- Style needs no instructions: the hook fixes it as Claude writes, and `composer check` catches what's left.
- A path-scoped rule doesn't load while the agent is planning, nor when it edits through a shell command, so `AGENTS.md` keeps a one-line summary of the most important ones.
- If Cursor or Copilot don't follow the pointers, the fix is to generate their files from `.claude/rules/` and check for drift in CI, not to copy by hand.
