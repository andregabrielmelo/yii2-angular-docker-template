# 020. An opt-in Git pre-commit hook for the PHP code style

Status: Accepted (2026-12-31)

## Context

PHP-CS-Fixer enforces the code style ([ADR 007](007-php-conventions.md)). Claude Code fixes each file it edits ([ADR 019](019-rules-for-coding-agents.md)), and CI runs `composer check`. A person editing by hand, or another agent, only finds a style error once CI fails on the pushed branch. [PHP: The Right Way](https://phptherightway.com/#code_style_guide) suggests checking the style in a pre-commit hook on the staged files (`phpcs --filter=GitStaged`), so violations never enter the repository.

Hook managers (Husky, CaptainHook, GrumPHP, pre-commit) would add a dependency to a template that has none for this. Git's own `core.hooksPath` is enough.

## Decision

- **`.githooks/pre-commit`**, a POSIX shell script in the repository, runs `php-cs-fixer fix --dry-run --diff` in the `api` container on the staged backend PHP files (`backend/**/*.php`, `backend/bin/yii`). It refuses the commit on a violation and prints the diff and the fix (`composer cs:fix`).
- **Opt-in.** Each clone turns it on with `git config core.hooksPath .githooks`. Git can't turn a hook on by itself, and a template shouldn't change a developer's Git settings for them.
- **It never blocks for its own reasons.** When Docker or the `api` container isn't running, or the container mounts another checkout (a git worktree), it warns and lets the commit through: CI still checks.
- **It checks the working copy of the staged files, not the staged content.** A file staged in part is checked whole. Checking the index would need a stash or a temporary copy, which is more script than the case is worth.
- It checks the style only. PHPStan, PHPMD and the tests take too long for every commit, so they stay in `composer check`, `composer test` and CI.

## Consequences

- With the hook on, a style error stops the commit, with the exact diff, instead of failing CI later.
- Nothing changes for a clone that doesn't turn it on. CI stays the gate.
- `git commit --no-verify` skips it, as with any Git hook.
