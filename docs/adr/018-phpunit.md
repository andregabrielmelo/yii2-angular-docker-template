# 018. PHPUnit for the backend's tests, with an in-process HTTP client

Status: Accepted (2026-12-27)

## Context

The backend's tests ran on Codeception: four packages (codeception, module-asserts, module-rest, module-yii2), YAML suite files, actor classes generated into `tests/Support/_generated` (which PHPStan needed built before every run), and its own `Cest` style. Codeception runs on PHPUnit anyway. What the tests used from it was small: a transaction around each test, and module-yii2's connector, which runs a request through the application in-process.

## Decision

- The tests are PHPUnit (`phpunit.xml.dist`; suites `Unit` and `Functional`). `composer test` migrates the test database, syncs its RBAC tables, and runs `phpunit`.
- `tests/Support/TestCase` builds the application from `tests/_config/test.php` for each test and rolls back a transaction on the test database after it.
- `tests/Support/ApiTestCase` adds an in-process client modeled on module-yii2's `Connector\Yii2::doRequest()`: it sets up the request, recreates `request`, `response`, `user` and `requestId`, runs `handleRequest()`, and hands an HTTP or user exception to the error handler, as a real request would. `get()`, `post()`, `patch()`, `put()` and `delete()` return a `TestResponse` (`assertStatus()`, `assertJsonContains()`, `json()`, `header()`); `signInAs()`, `signInWith()` and `haveUser()` sign in and create users through `UserService`. `TestMailer` keeps what the app sends, for `sentEmails()`.
- `tests/_bootstrap.php` defines `YII_ENABLE_ERROR_HANDLER` false, so Yii's handler doesn't replace PHPUnit's.

## Consequences

- One test runner and no generated code: PHPStan analyses the tests as they are.
- Any other exception (a `StaleObjectException`, a bug) reaches the test, which can catch it; `ErrorHandlerTest` checks how such exceptions are answered.
- The client and its assertions are ours to keep: an assertion a test needs and `TestResponse` lacks gets added there.
