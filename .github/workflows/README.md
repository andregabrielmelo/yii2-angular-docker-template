# GitHub Actions workflows

| Workflow | Runs on | Job (check name) | What it does |
|---|---|---|---|
| [`backend.yml`](backend.yml) | pushes to `main`/`develop` and PRs into them that touch the backend; manual | `Backend` | Composer validate, normalize, PSR-4, audit and dependency checks, code style, PHPStan, PHPMD, Rector, and the Unit and Functional suites against PostgreSQL |
| [`frontend.yml`](frontend.yml) | pushes to `main`/`develop` and PRs into them that touch the frontend; manual | `Frontend` | Format check, lint, tests and the production build |
| [`images.yml`](images.yml) | pushes to `main`/`develop` and PRs into them that touch either app or `deploy/`; manual | `Images` | Builds the production images and smoke-tests the stack; on `main`, pushes them to ghcr.io tagged with the commit and `latest`, then deploys once `DEPLOY_HOST` is set |
| [`codeql.yml`](codeql.yml) | pushes to `main`/`develop`, PRs into them, weekly | `CodeQL (<language>)` | Security and quality scan of the TypeScript and the workflows |
| [`pr-conventions.yml`](pr-conventions.yml) | every PR | `Gitflow branch`, `Conventional Commits` | Branch name and target, commit messages |
| [`secret-scan.yml`](secret-scan.yml) | every PR, pushes to `main`/`develop` | `Secret scan` | gitleaks over the whole history |

A feature PR into `develop` runs the workflows for the parts it touches, plus CodeQL, the conventions and the secret scan. A release PR into `main` runs the same. Merging it runs `images.yml` on `main`, which pushes the images it just tested and, once `DEPLOY_HOST` is set, deploys them ([`deploy/README.md`](../../deploy/README.md)).

## `backend.yml`

One job, **`Backend`**, in the same containers developers use: it builds `compose.yaml`'s `api` image (as the runner's user, so files it writes in `backend/` stay writable) and starts its PostgreSQL, whose init scripts create the test database. Then, each with `docker compose run --rm api`:
1. `composer install`, with Composer's cache in `.composer-cache` (`COMPOSER_CACHE`), kept between runs by `actions/cache` keyed on `composer.lock`.
2. `composer check`: `composer validate --strict`, `composer normalize --dry-run`, the PSR-4 check (`composer dump-autoload --strict-psr --dry-run`), PHP-CS-Fixer (with the template's rule in `backend/tools/`), PHPStan (level 8, strict rules, disallowed calls, PHPUnit and deprecation rules), PHP Mess Detector (`phpmd.xml`), Rector (dry run), composer-require-checker and composer-unused.
3. `composer audit --locked`: known vulnerabilities in the locked packages.
4. `composer test`: migrates the test database, syncs RBAC, and runs the Unit and Functional suites.

It runs on pushes to `main`/`develop`, on PRs into them that touch `backend/**`, `docker/**` (the database's init scripts), `compose.yaml` or the workflow itself, and on `workflow_dispatch`.

## `frontend.yml`

One job, **`Frontend`**, on Node 24 (as `frontend/Dockerfile`; `package-lock.json` is npm 12's, which Node 22's npm 10 rejects):
1. `npm ci`, with the npm cache keyed on `frontend/package-lock.json`.
2. `npm run format:check` (Prettier).
3. `npm run lint`: ESLint (strictTypeChecked), the theme token check and the folder structure check.
4. `npm test` (Vitest, once).
5. `npm run build`, the production build.

It runs on pushes to `main`/`develop`, on PRs into them that touch `frontend/**` or the workflow itself, and on `workflow_dispatch`.

## `images.yml`

One job, **`Images`**, runs [`scripts/smoke-test.sh`](../../scripts/smoke-test.sh): it builds the `api` (target `prod`) and `web` images, starts `deploy/compose.prod.yaml` with throwaway secrets, and checks the app, a deep link, a 404, the security headers, the cache headers, signing in, refreshing the token and an authenticated request. A failed check prints the stack's logs.

On a push to `main` only, it then tags the images it tested and pushes them as `ghcr.io/<owner>/<repo>/api:<commit SHA>` and `.../web:<commit SHA>`, and as `:latest`, logging in with the workflow's `GITHUB_TOKEN` (`packages: write`, asked for by this job alone), and writes the `API_IMAGE`/`WEB_IMAGE` lines for the server's `.env` to the run's summary. The server runs `latest`; rolling back is `deploy.sh <an older SHA>`. Once the repository variable `DEPLOY_HOST` is set, the **`Deploy`** job (environment `production`, secrets `DEPLOY_SSH_KEY` and `DEPLOY_KNOWN_HOSTS`) then runs `deploy/server/deploy.sh` on the server over SSH, which pulls and starts `latest`; until then it is skipped. If the packages were first pushed by hand, give this repository write access in each package's settings (Manage Actions access), or the push is refused. New GHCR packages are private: make them public, or log the server in to ghcr.io with a token that can read packages.

It runs on pushes to `main`/`develop`, on PRs into them that touch `backend/**`, `frontend/**`, `deploy/**`, the smoke test or the workflow itself, and on `workflow_dispatch`.

## `codeql.yml`

[CodeQL](https://codeql.github.com/) analyzes `javascript-typescript` and `actions` (the workflows themselves) with the `security-and-quality` queries. CodeQL has no PHP analyzer; the backend's static checks are PHPStan, Rector and `composer audit` in `Backend`. `build-mode: none` reads the source without building it. It runs on pushes to `main`/`develop`, PRs into them, and weekly, so new queries reach unchanged code. Findings appear in the Security tab (Code scanning) and on the PR.

## `pr-conventions.yml`

It runs on every PR and enforces the [Git workflow rules](../../CLAUDE.md#git-workflow) in plain shell, with no third-party actions:
- **Gitflow branch:** `feature/*` may only target `develop`. Only `release/*` and `hotfix/*` may target `main`.
- **Conventional Commits:** every non-merge commit in the PR must match `<type>[(scope)][!]: <description>`.

## `secret-scan.yml`

Runs [gitleaks](https://github.com/gitleaks/gitleaks) over the **whole git history** on every PR and on pushes to `main`/`develop`, and fails on anything that looks like a credential. It scans every commit, not only the PR's, because a secret removed in a later commit is still leaked.
- **CLI, not `gitleaks-action`**, which needs a paid license for organization-owned repositories. The release archive is pinned by version and SHA-256 (`GITLEAKS_VERSION`/`GITLEAKS_SHA256`, from the release's `checksums.txt`). Dependabot can't bump it, so update both together by hand.
- **False positives** go in a `.gitleaksignore` at the root, by fingerprint (printed in the log), each with a comment saying what it is. Never exempt whole paths or file types.
- **If it catches a real secret, rotate it first.** Removing it from the branch doesn't un-leak it. Then rewrite the branch's history before it merges.

## Conventions shared by every workflow

- **Triggers:** build workflows run on `push` to `main` and `develop` and on pull requests into them, not on pushes to every branch, so a `feature/*` branch with an open PR runs once. Use `workflow_dispatch` (Run workflow) to build a branch that has no PR yet.
- **Path filters:** `backend.yml`, `frontend.yml` and `images.yml` run only when their part changed. See [Required checks](#required-checks).
- **Concurrency:** a newer commit on the same PR cancels the run in progress. Runs on `main` and `develop` are never cancelled.
- **Least-privilege token:** every workflow declares `permissions: contents: read`; a job that needs more asks for it itself (`packages: write` for `Images`, `security-events: write` for CodeQL).
- **Pinned actions:** every `uses:` points at a full commit SHA with the version as a trailing comment (`actions/checkout@<sha> # v7.0.1`). Dependabot keeps both current; don't hand-edit one without the other.
- **`persist-credentials: false`** on every checkout, since no workflow pushes back to the repository.
- **`timeout-minutes`** on every job.
- **Values from a PR** (branch names, SHAs, the repository name) reach scripts through `env:`, never `${{ }}` inside `run:`.

## Required checks

Protect `main` with a ruleset (Settings → Rules) requiring **`Backend`**, **`Frontend`**, **`Images`**, **`Gitflow branch`**, **`Conventional Commits`** and **`Secret scan`**; `develop` can require the same.

- **Path filters and required checks don't mix.** A workflow skipped by its path filter never reports, so its required check waits forever. When a PR into `main` doesn't touch one part, run that workflow by hand on its branch (Actions → the workflow → Run workflow): the check is attached to the commit, so that run satisfies the PR.
- **Don't require a matrix job** such as `CodeQL (actions)`: a skipped one reports under its unexpanded name, which never matches.

Renaming a required job means updating the ruleset too.

## Dependency updates

Dependabot (`.github/dependabot.yml`) opens weekly PRs into `develop` for Composer (`backend/`), npm (`frontend/`), the GitHub Actions, the Dockerfiles' base images and the images in both Compose files. Packages released together are grouped into one PR (Yii, PHPUnit, the static analysis tools; Angular, Spartan, lint, Tailwind, tests). It never proposes a new major base image or PostgreSQL, nor PHP 8.6 before Yii supports it: move those by hand. Its commits are `build(deps): ...`, so they pass the Conventional Commits check, and `dependabot/*` branches pass the Gitflow check into `develop`.

## Status badges

```markdown
![Backend](https://github.com/<owner>/<repo>/actions/workflows/backend.yml/badge.svg)
![Frontend](https://github.com/<owner>/<repo>/actions/workflows/frontend.yml/badge.svg)
![Images](https://github.com/<owner>/<repo>/actions/workflows/images.yml/badge.svg)
![CodeQL](https://github.com/<owner>/<repo>/actions/workflows/codeql.yml/badge.svg)
```
