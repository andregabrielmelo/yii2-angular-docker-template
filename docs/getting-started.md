# Getting started

From an empty folder to your own project running locally, under its own name, with CI.

## 1. Make the repository yours

On GitHub, **Use this template**, or copy it:

```bash
git clone --depth 1 <template-url> acme-tasks
cd acme-tasks
rm -rf .git && git init -b main
```

## 2. Rename it

```bash
scripts/rename-template.sh "Acme Tasks"          # the slug, acme-tasks, comes from the name
scripts/rename-template.sh "Acme Tasks" acme     # or choose it
```

It puts the name where people see it (the top bar, the page title, emails) and the slug where machines do: the Compose project (containers, networks, volumes), the production image names, the browser's storage, lock and channel keys, and the Composer and npm package names. With Docker running it also refreshes `backend/composer.lock`'s hash, which covers the package name. Then it deletes itself. Review what it changed with `git diff`.

[`PLAN.md`](../PLAN.md) records how the template was built; delete it or keep it for reference. Replace `README.md`'s description with your project's, and `LICENSE` if yours differs.

## 3. Run it

You need Docker with Compose v2.

```bash
cp .env.example .env       # optional: every value has a default
docker compose up -d
```

The first start installs the Composer and npm packages and creates the database, so it takes a few minutes. Then:

- <http://localhost:4200>: the app. The database starts with no users: register an account from the sign-in page and confirm it from Mailpit. Nothing creates an admin for now.
- <http://localhost:8025>: Mailpit, where the emails the API sends (confirm your address, reset your password) arrive.

[USAGE.md](../USAGE.md) lists every command.

## 4. First commit, Gitflow

```bash
git add -A && git commit -m "chore: start from the yii2-angular-docker template"
git branch develop
git checkout -b feature/<first-feature> develop
```

Work happens on `feature/*` branches, merged into `develop` through PRs; releases go from `develop` to `main` ([CLAUDE.md](../CLAUDE.md#git-workflow)). Commit messages are Conventional Commits.

Optionally, let Git check the PHP code style before each commit (it runs PHP-CS-Fixer on the staged backend files in the `api` container; [ADR 020](adr/020-opt-in-pre-commit-hook.md)):

```bash
git config core.hooksPath .githooks
```

## 5. GitHub

Push `main` and `develop`, then:

- **Rulesets** (Settings → Rules): protect `main` (and `develop`) and require the checks `Backend`, `Frontend`, `Images`, `Gitflow branch`, `Conventional Commits` and `Secret scan` ([.github/workflows/README.md](../.github/workflows/README.md#required-checks)).
- **Code scanning** shows CodeQL's results once the first run finishes; **Dependabot** opens its first PRs within a week.
- **Packages:** merging into `main` pushes `ghcr.io/<owner>/<repo>/api` and `/web`. They start private: make them public, or give the server a token that can read them.

## 6. Build something

[Adding a feature, step by step](adding-a-feature.md) adds a complete resource, from the migration to the page and the tests. [AGENTS.md](../AGENTS.md) has the rules the code follows, and [the ADRs](adr/) the reasons.

## 7. Deploy

[deploy/README.md](../deploy/README.md): one host with Docker, a TLS proxy in front, the images CI pushed, and an env file with your secrets. Check the production stack locally first with `scripts/smoke-test.sh`.
