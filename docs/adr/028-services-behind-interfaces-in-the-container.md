# 028. Services are plain classes behind an interface, built by the container

Status: Accepted (2026-12-26).

## Context

`UserService` was a `yii\base\Component`. Its settings were public properties with made-up defaults, set from `config/common.php`, and its methods fetched `jwt`, `mailer` and `security` with `Instance::ensure()` as they ran. It used nothing `Component` offers (events, behaviors, `init()`). Its dependencies were hidden, a missing setting fell back to a default instead of failing, and callers depended on the concrete class. It is also the example every new service copies ([Adding a feature](../adding-a-feature.md)).

## Decision

- A service in `core/services/` is a plain `final readonly` class, not a `Component`. Its constructor takes every component it uses and every setting, and gives them no defaults.
- It implements an interface beside it, `<Name>ServiceInterface` (the `Interface` suffix, like Yii's `MailerInterface`). The interface holds the doc comments: what each method does, returns and throws.
- `config/common.php` binds the interface in `container.singletons` (one instance per application) with a factory closure that calls the constructor:

  ```php
  UserServiceInterface::class => static fn(): UserServiceInterface => new UserService(
      jwt: Instance::ensure('jwt', Jwt::class),
      mailer: Instance::ensure('mailer', MailerInterface::class),
      security: Instance::ensure('security', Security::class),
      appUrl: $appUrl,
      senderEmail: $mailerFrom,
      senderName: $appName,
  ),
  ```

  The `env()` settings are read when the configuration loads, so a missing one still stops the app at startup ([ADR 020](020-required-environment-variables.md)).
- Callers type-hint the interface: controllers take it in their constructor, and tests ask `Yii::$container` for it.

A factory closure, not autowiring with `'__construct()'` for the settings. Autowiring `Jwt` or `Security` would mean defining those classes in the container as their application components. That recurses, because Yii builds the `jwt` and `security` components through `Yii::$container->get()` of the same class. `Instance::of('jwt')` as a constructor parameter doesn't work either: the container resolves it as its own definition `jwt`, not the application component. The closure is also the most explicit option, and `ManagerInterface` already uses one.

## Consequences

- A service's dependencies are in its constructor and its wiring is in one place. A test can build one with stand-ins, or ask the container for the real one.
- An interface with one implementation is one more file per service. It is the seam for a second implementation or a test double, and it keeps callers off the concrete class.
- A service whose factory uses a web-only component (`jwt`) can't be built in the console. The factory runs only when something asks for the service, so the console starts fine as long as nothing there does.
