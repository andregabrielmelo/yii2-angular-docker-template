# 006. Services are plain classes behind an interface, built by the container

Status: Accepted (2026-12-26)

## Context

A service written as a `yii\base\Component` keeps its settings in public properties with made-up defaults, and fetches components from `Yii::$app` as it runs. Its dependencies are hidden, a missing setting quietly falls back to a default, and callers depend on the concrete class.

## Decision

- A service is a `final readonly` class in `domain/<feature>/services/`. Its constructor takes every component and setting it uses, with no defaults.
- It implements `<Name>ServiceInterface` next to it. The interface holds the doc comments: what each method does, returns and throws.
- `config/common.php` binds the interface in `container.singletons` with a factory closure that calls the constructor. The `env()` settings are read when the configuration loads, so a missing one stops the app at startup ([003](003-configuration-from-environment-variables.md)).
- Callers type-hint the interface: controllers in their constructor, tests through `Yii::$container->get()`.

The factory is a closure, not autowiring. Yii builds `jwt` and `security` through the container, so mapping their classes to the application components would recurse.

## Consequences

- A service's dependencies are visible in its constructor, and all the wiring is in one file. `UserService` is the example new services copy.
- Each service has one more file, its interface: the seam for a test double.
- A service whose factory uses a web-only component (`UserService` uses `jwt`) can't be built in the console. Factories run lazily, so the console starts fine as long as nothing there asks for it.
