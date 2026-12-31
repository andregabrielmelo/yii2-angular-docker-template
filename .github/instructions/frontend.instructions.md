---
applyTo: "frontend/**"
---

# Frontend instructions

These extend [`AGENTS.md`](../../AGENTS.md); read it first. [Adding a feature, step by step](../../docs/adding-a-feature.md) (steps 7 to 9) shows a complete feature; [`frontend/README.md`](../../frontend/README.md) describes the session and the error handling.

## Structure

```
src/app/
├── core/        what the app runs on: constants/, enums/ (Permission), interceptors/, router/ (guards), services/ (AuthService, CurrentUserService, ThemeService), types/ (User, CurrentUser, problem.ts)
├── shared/      what features reuse: components/ (layouts, data-table, field-errors...), validators/, ui/ (Spartan), testing/
└── features/<feature>/
    ├── <feature>.routes.ts   loaded by app.routes.ts with loadChildren
    ├── pages/<name>-page/    one per route
    ├── components/<name>/    named for the feature's entity and what it does (project-form-dialog)
    ├── services/             the feature's API calls
    └── types/                the API shapes the feature uses, written by hand
```

Features never import each other; no folder exists empty. `npm run lint` checks both.

## HTTP and the session

- Call the API with relative `api/v1/...` URLs (`API_BASE`). The interceptor adds the bearer token (kept in `localStorage`, ADR 013), refreshes it in its last hour, and on a 401 sends the user to `/auth/login?returnUrl=...`; pages don't handle 401.
- Types: written by hand, mirroring the backend's `fields()` and request models (snake_case). Change them in the same change as the endpoint (ADR 010).
- Guard routes with `permissionGuard(Permission.X)`; show or hide actions with `CurrentUserService.hasPermission()`. The API enforces permissions regardless.

## Components

- Standalone, `ChangeDetectionStrategy.OnPush`, signals (`signal`, `computed`, `linkedSignal`), `rxResource` for data a page loads, `inject()` for dependencies, `input()`/`output()`.
- Page state that should survive a reload (page, sort, search) lives in the URL: route inputs plus `injectTableQuery`.

## Forms and errors

```ts
protected readonly form = form(this.model, (path) => {
  required(path.name, { message: 'Give the project a name.' });
  maxLength(path.name, 100, { message: 'Use at most 100 characters.' });
});

return submit(this.form, async () => {
  try { /* await firstValueFrom(save) */ return undefined; }
  catch (error) {
    const fieldErrors = fieldErrorsFrom(error, { name: this.form.name });
    if (fieldErrors.length === 0) this.error.set(problemMessage(error, 'Could not save.'));
    return fieldErrors;
  }
});
```

- Signal Forms only; `<app-field-errors [field]="form.x" for="x-id" />` under each control.
- 409 (someone else changed it): say so and reload. Decide on the status and `code` (`ErrorCode`), show the API's `message` (`problemMessage()`).

## UI

- Spartan components from `shared/ui` (`ng g @spartan-ng/cli:ui <name>` adds one), imported as `@spartan-ng/helm/<name>`; lucide icons through `@ng-icons`.
- Theme tokens only (`bg-background`, `text-muted-foreground`, `text-destructive`); no palette colors or `dark:` variants.
- Lists: `app-data-table` with an `actions` column; create and edit in a dialog component that saves itself; destructive actions confirmed in `hlm-alert-dialog`; success as a `toast`.

## Accessibility

Every control has a label; icon-only buttons have an `aria-label`; errors are `role="alert"`, confirmations `role="status"`; the current nav link has `ariaCurrentWhenActive="page"`.

## Tests

Vitest specs next to the file (`*.spec.ts`), run with `npm test`. `provideHttpClientTesting()` and `HttpTestingController` for requests; a fake `CurrentUserService` for permissions; overlays found in `document` through `shared/testing` (`button`, `dialog`, `menuItemNames`). After a save that reloads a list, let the promise settle and `TestBed.tick()` rather than `whenStable()`, which waits for the unanswered request.

## Checks

`npm run format:check`, `npm run lint` (ESLint, theme tokens, structure), `npm test` and `npm run build` must pass.
