# 003. Services are plain classes behind an interface, built by the container

Status: Accepted (2026-12-26)

## Context

A service written as a `yii\base\Component` keeps its settings in public properties with made-up defaults and fetches components with `Instance::ensure()` as it runs. Its dependencies are hidden, a missing setting falls back to a default instead of failing, and callers depend on the concrete class. `UserService` is the example every new service copies ([Adding a feature](../adding-a-feature.md)).

## Decision

- A service in `core/services/` is a plain `final readonly` class. Its constructor takes every component it uses and every setting, with no defaults.
- It implements an interface beside it, `<Name>ServiceInterface`, which holds the doc comments: what each method does, returns and throws.
- `config/common.php` binds the interface in `container.singletons` with a factory closure that calls the constructor (`new UserService(jwt: Instance::ensure('jwt', Jwt::class), ..., appUrl: $appUrl)`). The `env()` settings are read when the configuration loads, so a missing one stops the app at startup ([006](006-configuration-from-required-environment-variables.md)).
- Callers type-hint the interface: controllers take it in their constructor, and tests ask `Yii::$container` for it.

A factory closure, not autowiring. Yii builds the `jwt` and `security` components through `Yii::$container->get()` of their class, so mapping those classes to the components in the container recurses, and `Instance::of('jwt')` as a constructor parameter resolves the container definition `jwt`, not the application component.

## Consequences

- A service's dependencies are in its constructor and its wiring in one place. A test can build one with stand-ins, or ask the container for the real one.
- An interface with one implementation is one more file per service: the seam for a second implementation or a test double.
- A service whose factory uses a web-only component (`jwt`) can't be built in the console. The factory runs only when something asks for the service, so the console starts fine as long as nothing there does.
