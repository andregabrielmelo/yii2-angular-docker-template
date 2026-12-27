#!/bin/sh
# Claude Code PostToolUse hook: runs PHP-CS-Fixer on a backend PHP file right after Claude
# edits it, so the style rules (imports, plain is_string(), "$name"...) never need prose.
# Best effort: it does nothing, and never blocks, when Docker or this checkout's api
# container isn't running. Reads the hook's JSON on stdin.

input=$(cat)
if command -v jq >/dev/null 2>&1; then
    file=$(printf '%s' "$input" | jq -r '.tool_input.file_path // empty')
else
    file=$(printf '%s' "$input" | sed -n 's/.*"file_path"[[:space:]]*:[[:space:]]*"\([^"]*\)".*/\1/p' | head -n 1)
fi

root=${CLAUDE_PROJECT_DIR:-$(pwd)}
case "$file" in
    "$root"/backend/*.php) ;;
    *) exit 0 ;;
esac

command -v docker >/dev/null 2>&1 || exit 0
cd "$root" || exit 0
container=$(docker compose ps -q api 2>/dev/null)
[ -n "$container" ] || exit 0

# Only when the container runs this checkout's backend: a git worktree shares the compose
# project name with the main checkout, and fixing there would change the wrong file.
mounted=$(docker inspect -f '{{range .Mounts}}{{if eq .Destination "/app"}}{{.Source}}{{end}}{{end}}' "$container" 2>/dev/null)
[ "$mounted" = "$root/backend" ] || exit 0

# Twice: the import rules settle over two runs (backend/.php-cs-fixer.dist.php).
for _ in 1 2; do
    docker compose exec -T api vendor/bin/php-cs-fixer fix --quiet --path-mode=intersection "${file#"$root"/backend/}" >/dev/null 2>&1
done
exit 0
