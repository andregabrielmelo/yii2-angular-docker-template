# 008. PHPUnit, with an in-process HTTP client

Status: Accepted (2026-12-27)

## Context

The tests ran on Codeception: four packages, YAML suites, generated actor classes that PHPStan needed built first, and its own `Cest` style. Codeception runs on PHPUnit anyway. The tests used only two things from it: a transaction around each test, and running a request through the application in-process.

## Decision

- The tests are PHPUnit (`phpunit.xml.dist`, suites `Unit` and `Functional`). `composer test` migrates the test database, syncs its RBAC tables and runs `phpunit`.
- `tests/Support/TestCase` builds the app from `tests/_config/test.php` for each test and rolls back a transaction afterwards.
- `tests/Support/ApiTestCase` adds an in-process client modeled on Codeception's Yii2 connector. `get()`, `post()`, `patch()`, `put()` and `delete()` return a `TestResponse`. `signInAs()`, `signInWith()` and `haveUser()` set up users, and `TestMailer` keeps sent emails.
- `tests/_bootstrap.php` turns Yii's error handler off, so PHPUnit's stays in charge.

## Consequences

- One test runner and no generated code: PHPStan analyses the tests as they are.
- An exception that isn't an HTTP or user exception reaches the test, which can assert on it.
- The client and its assertions are ours to maintain: add what a test needs to `TestResponse`.
