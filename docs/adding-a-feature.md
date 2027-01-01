# Adding a feature, step by step

This guide adds a complete feature to the template: **projects**, which signed-in users with the right permission list, search, create, edit, archive and delete. It goes through every layer in order: the table, the model, the API, the frontend's types, the page, and the tests on both sides. Every file below is the code of a working example, checked with `composer check`, `composer test`, `npm run lint` and `npm test`.

Follow it with your own resource's name in place of *project*. The commands run in the development stack (`docker compose up -d`).

| Step | Where | What |
| --- | --- | --- |
| 1 | `backend/src/migrations/` | The table |
| 2 | `backend/src/domain/projects/models/` | The model, from Gii |
| 3 | `backend/src/domain/users/enums/` | The permissions |
| 4 | `backend/src/modules/v1/projects/` | Search model, controller, route |
| 5 | `backend/tests/Functional/` | The API's tests |
| 6 | `frontend/src/app/core/`, `features/projects/types/` | Types and permissions |
| 7 | `frontend/src/app/features/projects/` | Service, routes, page, dialog |
| 8 | the same | The frontend's tests |
| 9 | | Check everything |

## 1. The table

```bash
docker compose exec api bin/yii migrate/create 'app\migrations\CreateProjectTable'
```

A name `Create<Name>Table` gets a table with the columns the core `ActiveRecord` knows: `version` (optimistic locking), `created_at`/`updated_at` and `created_by`/`updated_by`. Remove the ones the table shouldn't have; each turns a behavior on (`backend/README.md`, Models). Add the table's own columns:

`src/migrations/M<timestamp>CreateProjectTable.php`:

```php
<?php

declare(strict_types=1);

namespace app\migrations;

use app\core\db\Migration;

/**
 * Projects: a name, an optional description, and whether it's archived.
 */
final class M261214183951CreateProjectTable extends Migration
{
    public function safeUp(): void
    {
        $this->createTable('{{%project}}', [
            'id' => $this->bigPrimaryKey(),
            'name' => $this->string(100)->notNull(),
            'description' => $this->text(),
            'archived' => $this->boolean()->notNull()->defaultValue(false),
            ...$this->versionColumns(),
            ...$this->timestampColumns(),
            ...$this->blameColumns(),
        ]);
    }

    public function safeDown(): void
    {
        $this->dropTable('{{%project}}');
    }
}
```

```bash
docker compose exec api bin/yii migrate
```

`composer test` applies it to the test database by itself. A migration that needs a PostgreSQL extension creates it (`CREATE EXTENSION IF NOT EXISTS`): production databases don't run the development init scripts.

## 2. The model

Generate it with Gii:

```bash
docker compose exec api bin/yii gii/model --tableName=project --modelClass=Project --ns='app\domain\projects\models'
```

(or the Model Generator at <http://localhost:8080/gii>). The template in `resources/templates/gii/model/` writes a final, typed class on `app\core\db\ActiveRecord` with the columns as `@property` tags, `optimisticLock()` and a default-0 `version` rule (the table has a `version` column), and `fields()` listing the columns, the timestamps through `DateHelper::datetimeToIso8601()` and without anything that looks secret. Then tidy it:
- **keep only the rules for what a client may set.** Gii adds `safe` and `integer` rules for `created_at`, `created_by` and the like, which would let a request set them. The base class fills them;
- **keep only the fields clients need** in `fields()`;
- labels go through `Yii::t('app', ...)`, with their pt-BR translation in `resources/messages/pt-BR/app.php` (`MessagesTest` fails on a missing one).

Every model gets the base class's behaviors: timestamps, blame and the audit log (`audit_log`). `project` has all their columns, so `Project` keeps them all; a table without some of them gets a `behaviors()` from Gii that unsets them, and a model that shouldn't be audited unsets `AuditLogBehavior::NAME` the same way.

`src/domain/projects/models/Project.php`:

```php
<?php

declare(strict_types=1);

namespace app\domain\projects\models;

use app\core\db\ActiveRecord;
use app\core\helpers\DateHelper;
use Yii;

/**
 * A project: a name, an optional description, and whether it's archived.
 *
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property bool $archived
 * @property int $version
 * @property string $created_at
 * @property string $updated_at
 * @property int|null $created_by
 * @property int|null $updated_by
 */
final class Project extends ActiveRecord
{
    public static function tableName(): string
    {
        return '{{%project}}';
    }

    /**
     * The `version` column: an update from a stale copy throws StaleObjectException (a 409).
     */
    public function optimisticLock(): string
    {
        return 'version';
    }

    /**
     * Only what a client may set: the timestamps and blame are the base class's.
     */
    public function rules(): array
    {
        return [
            [['name', 'description'], 'trim'],
            [['description'], 'default', 'value' => null],
            [['name'], 'required'],
            [['name'], 'string', 'max' => 100],
            [['description'], 'string', 'max' => 2000],
            [['archived'], 'boolean'],
            [['version'], 'integer'],
            [['version'], 'default', 'value' => 0],
        ];
    }

    public function attributeLabels(): array
    {
        return [
            'name' => Yii::t('app', 'Name'),
            'description' => Yii::t('app', 'Description'),
            'archived' => Yii::t('app', 'Archived'),
        ];
    }

    /**
     * What clients see.
     *
     * @return array<int|string, string|callable>
     */
    public function fields(): array
    {
        return [
            'id',
            'name',
            'description',
            'archived',
            'version',
            'created_at' => static fn(self $model): ?string => DateHelper::datetimeToIso8601($model->created_at),
            'updated_at' => static fn(self $model): ?string => DateHelper::datetimeToIso8601($model->updated_at),
            'created_by',
            'updated_by',
        ];
    }
}
```

```php
// resources/messages/pt-BR/app.php, in alphabetical order
'Archived' => 'Arquivado',
'Description' => 'Descrição',
```

Business rules that span more than one model, or that aren't about one record's fields, go in a service in `src/domain/projects/services/`, never in a controller: a plain class that takes its components and settings in its constructor, behind an interface that `config/common.php` binds and controllers inject (`UserServiceInterface` and `UserService` are the example, [ADR 006](adr/006-services-behind-interfaces.md)).

## 3. The permissions

Permissions are `<resource>:<action>` cases of `app\domain\users\enums\Permission`, the resource a case of `app\domain\users\enums\Resource`. An `ActiveController` with `$resource = Resource::Projects` checks `projects:read` (list, view) and `projects:write` (create, update, delete). `PermissionTest` fails if a permission's resource has no `Resource` case.

```php
// src/domain/users/enums/Resource.php
case Projects = 'projects';

// src/domain/users/enums/Permission.php
case ProjectsRead = 'projects:read';
case ProjectsWrite = 'projects:write';
// ...and in description():
self::ProjectsRead => 'See projects',
self::ProjectsWrite => 'Create, change and delete projects',
```

`Role::Admin` has every permission. To give them to other roles, list them in `Role::permissions()`. Then write them to the RBAC tables:

```bash
docker compose exec api bin/yii rbac/sync
```

(Starting the `api` container and the production `migrate` job run it too.) `rbac/sync` also removes roles and permissions the enums no longer have, along with their assignments: before removing a role, move its users to another one. [ADR 014](adr/014-rbac-roles-in-code.md) explains the design.

## 4. The API

The feature's web code lives in a folder of the `v1` module, `src/modules/v1/projects/`, with `controllers/`, `searches/` and, for actions that aren't CRUD, `requests/` ([ADR 009](adr/009-versioned-urls.md): the module serves `/api/v1/`).

**The search model** turns the list's query string into a query. It extends `app\core\base\SearchModel` (the type of the controller's `$searchModelClass`), which has `q` (a text search, at most 200 characters) and loads and validates the parameters (a 422 when one is invalid). The feature adds its filters (attributes, and rules after `...parent::rules()`) and builds the query in `query()`, with the columns qualified by the table name. `textMatches()` matches `q` against columns ignoring case and accents (`unaccent` and `ILIKE`, `%` and `_` taken literally). The controller handles `page`, `limit` and `sort`, and the serializer handles `fields` and `expand`, which only shape the JSON: the query reads every column. So `query()` eager-loads (`with()`) the relations the list's clients expand, or each row costs a query. A boolean in a query string arrives as `true`/`false` (what the browser sends) or `1`/`0`. The [to-do list](../TODO.md) has the design for narrowing the select from `fields`, which is left for later:

`src/modules/v1/projects/searches/ProjectSearch.php`:

```php
<?php

declare(strict_types=1);

namespace app\modules\v1\projects\searches;

use app\core\base\SearchModel;
use app\domain\projects\models\Project;
use Override;
use yii\db\ActiveQuery;

/**
 * The projects list: `q` searches the name and description (ignoring case and accents);
 * `archived` filters.
 *
 * @extends SearchModel<Project>
 */
final class ProjectSearch extends SearchModel
{
    public mixed $archived = null;

    public function rules(): array
    {
        // A query string says `true` or `false` (or 1 and 0).
        return [...parent::rules(), [['archived'], 'in', 'range' => ['true', 'false', '1', '0']]];
    }

    #[Override]
    protected function query(): ActiveQuery
    {
        $projectTableName = Project::tableName();
        $query = Project::find();
        if (is_string($this->q) && $this->q !== '') {
            $query->andWhere($this->textMatches("$projectTableName.name", "$projectTableName.description"));
        }
        if (is_string($this->archived) && $this->archived !== '') {
            $query->andWhere(["$projectTableName.archived" => filter_var($this->archived, FILTER_VALIDATE_BOOL)]);
        }

        return $query;
    }
}
```

**The controller.** `ActiveController` gives Yii's `index`, `view`, `create`, `update` and `delete` actions, with the permission checks, pagination, sorting, optimistic locking (`version`, a 409 when stale), and Yii-shaped errors ([ADR 011](adr/011-yii-error-format.md)). It only needs the model, the search model and the `Resource` case. Override `checkAccess()` for a rule about one record, as `UsersController` does to stop admins deleting themselves.

`src/modules/v1/projects/controllers/ProjectsController.php`:

```php
<?php

declare(strict_types=1);

namespace app\modules\v1\projects\controllers;

use app\core\rest\ActiveController;
use app\domain\projects\models\Project;
use app\domain\users\enums\Resource;
use app\modules\v1\projects\searches\ProjectSearch;
use BackedEnum;
use Override;

/**
 * Projects: /api/v1/projects and /api/v1/projects/{id}, behind projects:read and projects:write.
 *
 * @extends ActiveController<Project>
 */
final class ProjectsController extends ActiveController
{
    #[Override]
    public string $modelClass = Project::class;
    #[Override]
    public ?string $searchModelClass = ProjectSearch::class;
    #[Override]
    public ?BackedEnum $resource = Resource::Projects;
}
```

**The controller map.** The `v1` module lists its controllers, so add the new one to `src/modules/v1/Module.php`:

```php
use app\modules\v1\projects\controllers\ProjectsController;
// ...
public $controllerMap = [
    'auth' => AuthController::class,
    'me' => MeController::class,
    'users' => UsersController::class,
    'projects' => ProjectsController::class,
];
```

**The route**, in `config/routes.php`. URL parsing is strict, so an unlisted URL is a 404. A `UrlRule` maps the REST verbs (`GET`/`POST /api/v1/projects`, `GET`/`PATCH`/`PUT`/`DELETE /api/v1/projects/{id}`):

```php
['class' => UrlRule::class, 'prefix' => 'api/v1', 'pluralize' => false, 'controller' => ['projects' => 'v1/projects']],
```

An action that isn't CRUD (`POST /api/v1/projects/{id}/archive`, say) is a method on the controller plus a rule of its own, as `/api/v1/users/me` has. Its input is a request model in `requests/`, checked with `$this->validate($model, $data)`, which throws the 422.

## 5. The API's tests

Functional tests send requests through the whole app, in-process, each inside a transaction that's rolled back ([ADR 008](adr/008-phpunit.md)). They extend `ApiTestCase`: `$this->signInWith('projects:read')` signs in as a new user holding exactly those permissions, `$this->signInAs(Role::Admin)` as an admin, and `get()`, `post()`, `patch()` and `delete()` return a `TestResponse`.

`tests/Functional/ProjectsTest.php`:

```php
<?php

declare(strict_types=1);

namespace tests\Functional;

use app\core\exceptions\ErrorCode;
use app\domain\projects\models\Project;
use tests\Support\ApiTestCase;
use yii\db\StaleObjectException;

/**
 * /api/v1/projects: projects:read and projects:write.
 */
final class ProjectsTest extends ApiTestCase
{
    public function testProjectsNeedThePermission(): void
    {
        $this->signInWith();

        $this->get('/api/v1/projects')->assertStatus(403);
    }

    public function testCreateListAndSearch(): void
    {
        $this->signInWith('projects:read', 'projects:write');
        $this->post('/api/v1/projects', ['name' => 'Ação social', 'description' => 'Food bank'])
            ->assertStatus(201)
            ->assertJsonContains(['name' => 'Ação social', 'archived' => false, 'version' => 0]);
        $this->post('/api/v1/projects', ['name' => 'Garden', 'archived' => true]);

        $response = $this->get('/api/v1/projects', ['q' => 'acao'])->assertStatus(200);
        $this->assertSame(['Ação social'], array_column($response->json()['items'], 'name'));

        $response = $this->get('/api/v1/projects', ['archived' => 'true']);
        $this->assertSame(['Garden'], array_column($response->json()['items'], 'name'));
    }

    public function testInvalidInputIsA422ByField(): void
    {
        $this->signInWith('projects:write');
        $response = $this->post('/api/v1/projects', ['name' => '', 'description' => str_repeat('x', 2001)]);

        $response->assertStatus(422)->assertJsonContains(['code' => ErrorCode::ValidationFailed->value]);
        $this->assertSame(['name', 'description'], array_keys($response->json()['errors']));
    }

    public function testReadingOnlyCantChange(): void
    {
        $this->signInWith('projects:read');

        $this->post('/api/v1/projects', ['name' => 'Garden'])->assertStatus(403);
    }

    public function testAStaleUpdateIsAConflict(): void
    {
        $this->signInWith('projects:read', 'projects:write');
        $project = new Project(['name' => 'Garden']);
        $this->assertTrue($project->save());

        $this->patch("/api/v1/projects/$project->id", ['name' => 'Kitchen garden', 'version' => 0])
            ->assertStatus(200)
            ->assertJsonContains(['name' => 'Kitchen garden', 'version' => 1]);

        // The test client rethrows the StaleObjectException the ErrorHandler answers as a 409.
        $this->expectException(StaleObjectException::class);
        $this->patch("/api/v1/projects/$project->id", ['name' => 'Orchard', 'version' => 0]);
    }

    public function testDeletedProjectsAreGone(): void
    {
        $this->signInWith('projects:read', 'projects:write');
        $project = new Project(['name' => 'Garden']);
        $this->assertTrue($project->save());

        $this->delete("/api/v1/projects/$project->id")->assertStatus(204);
        $this->get("/api/v1/projects/$project->id")->assertStatus(404);
    }
}
```

```bash
docker compose exec api composer test
docker compose exec api vendor/bin/phpunit --filter ProjectsTest    # just these
```

Rules a model or service holds on its own get unit tests in `tests/Unit/`.

## 6. The frontend's types and permissions

The frontend's request and response types are written by hand ([ADR 010](adr/010-snake-case-json-and-hand-written-types.md)): they mirror the model's `fields()` and what its rules accept, with the same snake_case names. Put the shapes the feature uses in its `types/`:

`src/app/features/projects/types/projects-model.ts`:

```ts
// Shapes of the API's /api/v1/projects endpoints: app\domain\projects\models\Project's fields() and rules().

import type { Page } from '../../../shared/types/page';

export interface Project {
  id: number;
  name: string;
  description: string | null;
  archived: boolean;
  /** Send it back on update to catch conflicting changes (409). */
  version: number;
  created_at: string;
  updated_at: string;
  created_by: number | null;
  updated_by: number | null;
}

/** A page of projects: GET /api/v1/projects. */
export type ProjectPage = Page<Project>;

/** POST /api/v1/projects and PATCH /api/v1/projects/{id}; send `version` on PATCH. */
export interface ProjectRequest {
  name: string;
  description?: string | null;
  archived?: boolean;
  version?: number;
}
```

Mirror the new permissions in `core/enums/permissions.ts`. The UI only shows or hides actions with them; the API enforces them:

```ts
export const Permission = {
  UsersRead: 'users:read',
  UsersWrite: 'users:write',
  ProjectsRead: 'projects:read',
  ProjectsWrite: 'projects:write',
} as const;
```

## 7. The feature

A feature is a folder, `src/app/features/projects/`, with `pages/`, `components/`, `services/` and `types/` as it needs them. Features never import each other; what several use goes in `shared/` (`npm run lint` checks the structure).

**The service** wraps the API; `toQueryParams` turns the table's state into `page`, `limit`, `sort` and `q`:

`src/app/features/projects/services/projects-service.ts`:

```ts
import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import type { Observable } from 'rxjs';
import type { Project, ProjectPage, ProjectRequest } from '../types/projects-model';
import { API_BASE } from '../../../core/constants/api-paths';
import { type TableQuery, toQueryParams } from '../../../shared/components/data-table/table-query';

const BASE = `${API_BASE}/projects`;

/** The projects API, /api/v1/projects (projects:read to list, projects:write to change). */
@Injectable({ providedIn: 'root' })
export class ProjectsService {
  private readonly http = inject(HttpClient);

  /** One page of the collection, sorted and searched by the API. */
  list(query: TableQuery): Observable<ProjectPage> {
    return this.http.get<ProjectPage>(BASE, { params: toQueryParams(query) });
  }

  create(request: ProjectRequest): Observable<Project> {
    return this.http.post<Project>(BASE, request);
  }

  /** Send the version the change was based on: a project changed since is a 409. */
  update(id: number, request: Partial<ProjectRequest>): Observable<Project> {
    return this.http.patch<Project>(`${BASE}/${id}`, request);
  }

  delete(id: number): Observable<void> {
    return this.http.delete<void>(`${BASE}/${id}`);
  }
}
```

**The routes**, behind the permission, loaded lazily from `app.routes.ts` under the signed-in layout:

`src/app/features/projects/projects.routes.ts`:

```ts
import type { Routes } from '@angular/router';
import { Permission } from '../../core/enums/permissions';
import { permissionGuard } from '../../core/router/permission-guard';

/** Projects (under the app layout, at /projects), for those with projects:read. */
export const PROJECTS_ROUTES: Routes = [
  {
    path: '',
    canActivate: [permissionGuard(Permission.ProjectsRead)],
    loadComponent: () =>
      import('./pages/project-list-page/project-list-page').then((m) => m.ProjectListPage),
  },
];
```

```ts
// app.routes.ts, among the AppLayout's children
{
  path: 'projects',
  loadChildren: () =>
    import('./features/projects/projects.routes').then((m) => m.PROJECTS_ROUTES),
},
```

And a link in the top bar (`shared/components/app-header/app-header.html`), shown with the permission:

```html
@if (canSeeProjects()) {
  <a hlmBtn variant="ghost" size="sm" routerLink="/projects" routerLinkActive="bg-muted" ariaCurrentWhenActive="page">
    Projects
  </a>
}
```

```ts
// app-header.ts
protected readonly canSeeProjects = computed(
  () => this.profile() !== null && this.currentUser.hasPermission(Permission.ProjectsRead),
);
```

**The page** is a TanStack table rendered by `shared/components/data-table`. The API sorts, searches and pages; the table's state lives in the URL (`/projects?page=2&sort=name&q=garden`) through the page's inputs and `injectTableQuery`, so reloading or sharing the link keeps it. Actions sit in a last column, destructive ones are confirmed in an alert dialog, and success is a toast:

`src/app/features/projects/pages/project-list-page/project-list-page.ts`:

```ts
import type { TemplateRef } from '@angular/core';
import {
  ChangeDetectionStrategy,
  Component,
  computed,
  inject,
  input,
  linkedSignal,
  signal,
  viewChild,
} from '@angular/core';
import type { HttpErrorResponse } from '@angular/common/http';
import { rxResource } from '@angular/core/rxjs-interop';
import { NgIcon, provideIcons } from '@ng-icons/core';
import { lucideEllipsis, lucidePencil, lucidePlus, lucideTrash2 } from '@ng-icons/lucide';
import { toast } from '@spartan-ng/brain/sonner';
import type { HlmAlertDialog } from '@spartan-ng/helm/alert-dialog';
import { HlmAlertDialogImports } from '@spartan-ng/helm/alert-dialog';
import { HlmButton } from '@spartan-ng/helm/button';
import { HlmDropdownMenuImports } from '@spartan-ng/helm/dropdown-menu';
import { createColumnHelper, injectTable } from '@tanstack/angular-table';
import { Permission } from '../../../../core/enums/permissions';
import { CurrentUserService } from '../../../../core/services/current-user-service';
import { problemMessage } from '../../../../core/types/problem';
import {
  DataTable,
  type DataTableFeatures,
  dataTableFeatures,
} from '../../../../shared/components/data-table/data-table';
import {
  type SortFields,
  injectTableQuery,
  toPage,
  toPageSize,
  toSearch,
} from '../../../../shared/components/data-table/table-query';
import { ProjectFormDialog } from '../../components/project-form-dialog/project-form-dialog';
import { ProjectsService } from '../../services/projects-service';
import type { Project } from '../../types/projects-model';

const column = createColumnHelper<DataTableFeatures, Project>();

/** The sortable columns and the API's `sort` field for each. */
const SortFieldsByColumn: SortFields = { name: 'name', archived: 'archived' };

/**
 * The projects. Reaching it requires projects:read; creating, editing and deleting require
 * projects:write. The API sorts, searches (name and description) and pages them, and the table's
 * state lives in the URL (`/projects?page=2&sort=name&q=garden`).
 */
@Component({
  selector: 'app-project-list-page',
  imports: [
    NgIcon,
    HlmAlertDialogImports,
    HlmButton,
    HlmDropdownMenuImports,
    DataTable,
    ProjectFormDialog,
  ],
  providers: [provideIcons({ lucideEllipsis, lucidePencil, lucidePlus, lucideTrash2 })],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './project-list-page.html',
})
export class ProjectListPage {
  private readonly projectsService = inject(ProjectsService);
  private readonly currentUser = inject(CurrentUserService);

  readonly page = input(1, { transform: toPage });
  readonly size = input(toPageSize(undefined), { transform: toPageSize });
  readonly sort = input<string | undefined>();
  readonly q = input('', { transform: toSearch });

  private readonly tableQuery = injectTableQuery(
    { page: this.page, size: this.size, sort: this.sort, q: this.q },
    SortFieldsByColumn,
    [{ id: 'name', desc: false }],
  );

  /** The page of projects the URL asks for, loaded again whenever it changes. */
  protected readonly projects = rxResource({
    params: () => this.tableQuery.query(),
    stream: ({ params }) => this.projectsService.list(params),
  });

  private readonly rows = computed(() =>
    this.projects.hasValue() ? this.projects.value().items : [],
  );
  /** How many projects match, kept while the next page loads so the pager doesn't jump. */
  private readonly totalCount = linkedSignal<number | undefined, number>({
    source: () => (this.projects.hasValue() ? this.projects.value()._meta.totalCount : undefined),
    computation: (total, previous) => total ?? previous?.value ?? 0,
  });
  protected readonly loadError = computed(() => {
    const error = this.projects.error();
    return error === undefined ? null : problemMessage(error, 'Could not load projects.');
  });

  protected readonly canWrite = computed(() =>
    this.currentUser.hasPermission(Permission.ProjectsWrite),
  );
  protected readonly deleteError = signal<string | null>(null);
  /** The project the delete confirmation is about. */
  protected readonly deleting = signal<Project | null>(null);
  private readonly deleteDialog = viewChild.required<HlmAlertDialog>('deleteDialog');
  private readonly formDialog = viewChild.required(ProjectFormDialog);

  private readonly actionsCell = viewChild.required<TemplateRef<unknown>>('actionsCell');
  private readonly actionsHeader = viewChild.required<TemplateRef<unknown>>('actionsHeader');

  private readonly readColumns = column.columns([
    // The name identifies the project, so it can't be hidden.
    column.accessor('name', { header: 'Name', sortFn: 'text', enableHiding: false }),
    column.accessor('description', {
      header: 'Description',
      enableSorting: false,
      cell: (context) => context.getValue() ?? '',
    }),
    column.accessor('archived', {
      header: 'Archived',
      sortFn: 'basic',
      enableGlobalFilter: false,
      cell: (context) => (context.getValue() ? 'Yes' : 'No'),
    }),
  ]);
  private readonly writeColumns = column.columns([
    ...this.readColumns,
    column.display({
      id: 'actions',
      header: () => this.actionsHeader(),
      cell: () => this.actionsCell(),
      enableHiding: false,
      enableSorting: false,
    }),
  ]);

  protected readonly table = injectTable(() => ({
    features: dataTableFeatures,
    columns: this.canWrite() ? this.writeColumns : this.readColumns,
    data: this.rows(),
    getRowId: (project) => String(project.id),
    rowCount: this.totalCount(),
    ...this.tableQuery.tableOptions(),
  }));

  create(): void {
    this.formDialog().openToCreate();
  }

  edit(project: Project): void {
    this.formDialog().openToEdit(project);
  }

  /** A project was created or changed (or changed elsewhere): show the list as it is now. */
  reload(): void {
    this.projects.reload();
  }

  confirmDelete(project: Project): void {
    this.deleting.set(project);
    this.deleteDialog().open();
  }

  deleteProject(close: () => void): void {
    const project = this.deleting();
    if (project === null) {
      return;
    }
    this.deleteError.set(null);
    this.projectsService.delete(project.id).subscribe({
      next: () => {
        close();
        toast.success(`Deleted ${project.name}`);
        this.projects.reload();
      },
      error: (error: HttpErrorResponse) => {
        close();
        this.deleteError.set(problemMessage(error, `Could not delete ${project.name}.`));
      },
    });
  }
}
```

`src/app/features/projects/pages/project-list-page/project-list-page.html`:

```html
<div class="space-y-6">
  <header class="flex items-start justify-between gap-4">
    <div>
      <h1 class="text-2xl font-semibold tracking-tight">Projects</h1>
      <p class="text-muted-foreground text-sm">Everything in progress, and what's archived.</p>
    </div>
    @if (canWrite()) {
      <button hlmBtn type="button" (click)="create()">
        <ng-icon name="lucidePlus" aria-hidden="true" />
        New project
      </button>
    }
  </header>

  @if (deleteError(); as message) {
    <p class="text-destructive text-sm" role="alert">{{ message }}</p>
  }

  <app-data-table
    label="Projects"
    filterPlaceholder="Search projects…"
    emptyMessage="No projects yet."
    noResultsMessage="No projects match your search."
    columnToggle
    paginated
    [table]="table"
    [loading]="projects.isLoading()"
    [error]="loadError()"
  />
</div>

<app-project-form-dialog (saved)="reload()" (conflict)="reload()" />

<ng-template #actionsHeader>
  <span class="sr-only">Actions</span>
</ng-template>

<ng-template #actionsCell let-context>
  <div class="flex justify-end">
    <button
      hlmBtn
      variant="ghost"
      size="icon-sm"
      type="button"
      align="end"
      [attr.aria-label]="'Actions for ' + context.row.original.name"
      [hlmDropdownMenuTrigger]="rowMenu"
      [hlmDropdownMenuTriggerData]="{ $implicit: context.row.original }"
    >
      <ng-icon name="lucideEllipsis" aria-hidden="true" />
    </button>
  </div>
</ng-template>

<ng-template #rowMenu let-row>
  <hlm-dropdown-menu class="w-40">
    <button hlmDropdownMenuItem type="button" (triggered)="edit(row)">
      <ng-icon name="lucidePencil" aria-hidden="true" />
      Edit
    </button>
    <button
      hlmDropdownMenuItem
      variant="destructive"
      type="button"
      (triggered)="confirmDelete(row)"
    >
      <ng-icon name="lucideTrash2" aria-hidden="true" />
      Delete
    </button>
  </hlm-dropdown-menu>
</ng-template>

<hlm-alert-dialog #deleteDialog="hlmAlertDialog">
  <hlm-alert-dialog-content *hlmAlertDialogPortal="let ctx">
    <hlm-alert-dialog-header>
      @if (deleting(); as project) {
        <h2 hlmAlertDialogTitle>Delete {{ project.name }}?</h2>
      }
      <p hlmAlertDialogDescription>It disappears from the list for everyone.</p>
    </hlm-alert-dialog-header>
    <hlm-alert-dialog-footer>
      <button hlmAlertDialogCancel variant="outline">Cancel</button>
      <button hlmAlertDialogAction variant="destructive" (click)="deleteProject(ctx.close)">
        Delete
      </button>
    </hlm-alert-dialog-footer>
  </hlm-alert-dialog-content>
</hlm-alert-dialog>
```

**The dialog** creates and edits. It's a Signal Form: the model is a signal, the schema holds the validators and their messages, and `submit()` returns the API's field errors (`fieldErrorsFrom`) so each shows under its field until it changes. Any other refusal shows the API's own message (`problemMessage`) above the form. An edit sends the `version` it started from; a 409 means someone else changed the project, so the page reloads it:

`src/app/features/projects/components/project-form-dialog/project-form-dialog.ts`:

```ts
import {
  ChangeDetectionStrategy,
  Component,
  computed,
  inject,
  output,
  signal,
  viewChild,
} from '@angular/core';
import { HttpErrorResponse, HttpStatusCode } from '@angular/common/http';
import { FormField, form, maxLength, required, submit } from '@angular/forms/signals';
import { toast } from '@spartan-ng/brain/sonner';
import { HlmButton } from '@spartan-ng/helm/button';
import { HlmCheckbox } from '@spartan-ng/helm/checkbox';
import { HlmDialog, HlmDialogImports } from '@spartan-ng/helm/dialog';
import { HlmFieldImports } from '@spartan-ng/helm/field';
import { HlmInput } from '@spartan-ng/helm/input';
import { HlmTextarea } from '@spartan-ng/helm/textarea';
import { type Observable, firstValueFrom } from 'rxjs';
import { problemMessage } from '../../../../core/types/problem';
import { FieldErrors } from '../../../../shared/components/field-errors/field-errors';
import { fieldErrorsFrom } from '../../../../shared/validators/server-errors';
import { ProjectsService } from '../../services/projects-service';
import type { Project } from '../../types/projects-model';

interface ProjectForm {
  name: string;
  description: string;
  archived: boolean;
}

/**
 * A project's form, in a dialog: creating one, or changing one. It saves itself, keeps a
 * refusal in place (each field's under it, anything else above the form), and hands the saved
 * project back through `saved`. A change made elsewhere meanwhile (409) closes nothing: the page
 * reloads and the user decides again.
 */
@Component({
  selector: 'app-project-form-dialog',
  imports: [
    FormField,
    FieldErrors,
    HlmButton,
    HlmCheckbox,
    HlmDialogImports,
    HlmFieldImports,
    HlmInput,
    HlmTextarea,
  ],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './project-form-dialog.html',
})
export class ProjectFormDialog {
  private readonly service = inject(ProjectsService);
  private readonly dialog = viewChild.required(HlmDialog);

  /** A project the dialog created or changed. */
  readonly saved = output<Project>();
  /** A change was refused because the project changed elsewhere: load it again. */
  readonly conflict = output();

  /** The project being changed, or null when creating one. */
  protected readonly editing = signal<Project | null>(null);
  protected readonly title = computed(() =>
    this.editing() === null ? 'New project' : 'Edit project',
  );
  protected readonly error = signal<string | null>(null);

  protected readonly model = signal<ProjectForm>({ name: '', description: '', archived: false });
  protected readonly form = form(this.model, (path) => {
    required(path.name, { message: 'Give the project a name.' });
    maxLength(path.name, 100, { message: 'Use at most 100 characters.' });
    maxLength(path.description, 2000, { message: 'Use at most 2000 characters.' });
  });

  openToCreate(): void {
    this.editing.set(null);
    this.open({ name: '', description: '', archived: false });
  }

  openToEdit(project: Project): void {
    this.editing.set(project);
    this.open({
      name: project.name,
      description: project.description ?? '',
      archived: project.archived,
    });
  }

  protected onSubmit(event: Event): Promise<boolean> {
    event.preventDefault();
    return submit(this.form, async () => {
      const value = this.model();
      const request = {
        name: value.name.trim(),
        description: value.description.trim() || null,
        archived: value.archived,
      };
      const project = this.editing();
      return project === null
        ? this.send(this.service.create(request), 'Could not create the project.')
        : this.send(
            this.service.update(project.id, { ...request, version: project.version }),
            'Could not save the project.',
          );
    });
  }

  private open(value: ProjectForm): void {
    this.form().reset(value);
    this.error.set(null);
    this.dialog().open();
  }

  /** Sends the save; on success closes and hands the project over, else says why in place. */
  private async send(request: Observable<Project>, fallback: string) {
    this.error.set(null);
    try {
      const project = await firstValueFrom(request);
      this.dialog().close();
      toast.success(`Saved ${project.name}`);
      this.saved.emit(project);
      return undefined;
    } catch (error) {
      if (!(error instanceof HttpErrorResponse)) {
        throw error;
      }
      if (error.status === HttpStatusCode.Conflict.valueOf()) {
        this.error.set(problemMessage(error, 'Someone changed this project. Close and try again.'));
        this.conflict.emit();
        return undefined;
      }
      const fieldErrors = fieldErrorsFrom(error, {
        name: this.form.name,
        description: this.form.description,
        archived: this.form.archived,
      });
      if (fieldErrors.length === 0) {
        this.error.set(problemMessage(error, fallback));
      }
      return fieldErrors;
    }
  }
}
```

`src/app/features/projects/components/project-form-dialog/project-form-dialog.html`:

```html
<hlm-dialog>
  <hlm-dialog-content *hlmDialogPortal class="sm:max-w-md">
    <hlm-dialog-header>
      <h2 hlmDialogTitle>{{ title() }}</h2>
    </hlm-dialog-header>

    <form novalidate (submit)="onSubmit($event)" [attr.aria-label]="title()" class="grid gap-4">
      @if (error(); as message) {
        <p class="text-destructive text-sm" role="alert">{{ message }}</p>
      }

      <hlm-field>
        <label hlmFieldLabel for="project-name">Name</label>
        <input
          hlmInput
          id="project-name"
          [formField]="form.name"
          aria-describedby="project-name-errors"
        />
        <app-field-errors [field]="form.name" for="project-name" />
      </hlm-field>

      <hlm-field>
        <label hlmFieldLabel for="project-description">Description (optional)</label>
        <textarea
          hlmTextarea
          id="project-description"
          rows="3"
          [formField]="form.description"
          aria-describedby="project-description-errors"
        ></textarea>
        <app-field-errors [field]="form.description" for="project-description" />
      </hlm-field>

      @if (editing() !== null) {
        <hlm-field orientation="horizontal">
          <hlm-checkbox inputId="project-archived" [formField]="form.archived" />
          <label hlmFieldLabel for="project-archived">Archived</label>
        </hlm-field>
      }

      <hlm-dialog-footer>
        <button hlmBtn hlmDialogClose variant="outline" type="button">Cancel</button>
        <button hlmBtn type="submit" [disabled]="form().submitting()">
          {{ editing() === null ? 'Create project' : 'Save' }}
        </button>
      </hlm-dialog-footer>
    </form>
  </hlm-dialog-content>
</hlm-dialog>
```

Use the theme's tokens only (`text-destructive`, `text-muted-foreground`; no palette colors or `dark:` variants), and Spartan's components from `shared/ui` (`ng g @spartan-ng/cli:ui <name>` adds one).

## 8. The frontend's tests

Specs sit next to what they test. The service's check the requests:

`src/app/features/projects/services/projects-service.spec.ts`:

```ts
import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ProjectsService } from './projects-service';

describe('ProjectsService', () => {
  function setup() {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    return {
      service: TestBed.inject(ProjectsService),
      httpMock: TestBed.inject(HttpTestingController),
    };
  }

  it('requests a page with the API query parameter names', () => {
    const { service, httpMock } = setup();

    service.list({ page: 2, perPage: 20, sort: '-name', q: 'garden' }).subscribe();

    httpMock.expectOne('api/v1/projects?page=2&limit=20&sort=-name&q=garden').flush({
      items: [],
      _meta: { totalCount: 0, pageCount: 0, currentPage: 2, perPage: 20 },
    });
    httpMock.verify();
  });

  it('creates, changes with the version, and deletes', () => {
    const { service, httpMock } = setup();

    service.create({ name: 'Garden', description: null, archived: false }).subscribe();
    const create = httpMock.expectOne('api/v1/projects');
    expect(create.request.method).toBe('POST');
    create.flush({});

    service.update(7, { name: 'Orchard', version: 3 }).subscribe();
    const update = httpMock.expectOne('api/v1/projects/7');
    expect(update.request.method).toBe('PATCH');
    expect(update.request.body).toEqual({ name: 'Orchard', version: 3 });
    update.flush({});

    service.delete(7).subscribe();
    const remove = httpMock.expectOne('api/v1/projects/7');
    expect(remove.request.method).toBe('DELETE');
    remove.flush(null, { status: 204, statusText: 'No Content' });
    httpMock.verify();
  });
});
```

The page's render it with a fake `CurrentUserService` and answer its requests with `HttpTestingController`. Overlays (dialogs, menus) render in `document`, which `shared/testing` searches. After a save that makes the page load the list again, let the promise finish and tick (`settle()`), rather than `whenStable()`, which would wait for that unanswered request:

`src/app/features/projects/pages/project-list-page/project-list-page.spec.ts`:

```ts
import { TestBed } from '@angular/core/testing';
import { signal } from '@angular/core';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { Router, provideRouter } from '@angular/router';
import { vi } from 'vitest';
import { ProjectListPage } from './project-list-page';
import type { Project } from '../../types/projects-model';
import { CurrentUserService } from '../../../../core/services/current-user-service';
import { Permission } from '../../../../core/enums/permissions';
import { button, dialog, rowAction } from '../../../../shared/testing/overlay';
import { aPage } from '../../../../shared/testing/page';
import { clearToasts, toastTitles } from '../../../../shared/testing/toasts';

const LIST_URL = 'api/v1/projects?page=1&limit=10';

function aProject(id: number, name: string, version = 0): Project {
  return {
    id,
    name,
    description: null,
    archived: false,
    version,
    created_at: '2026-12-14T10:00:00+00:00',
    updated_at: '2026-12-14T10:00:00+00:00',
    created_by: 1,
    updated_by: 1,
  };
}

describe('ProjectListPage', () => {
  afterEach(() => clearToasts());

  async function setup(permissions: string[], items = [aProject(7, 'Garden')]) {
    TestBed.configureTestingModule({
      imports: [ProjectListPage],
      providers: [
        provideRouter([]),
        provideHttpClient(),
        provideHttpClientTesting(),
        {
          provide: CurrentUserService,
          useValue: {
            hasPermission: (p: string) => permissions.includes(p),
            profile: signal({ id: 1 }),
          },
        },
      ],
    });
    const fixture = TestBed.createComponent(ProjectListPage);
    const httpMock = TestBed.inject(HttpTestingController);
    vi.spyOn(TestBed.inject(Router), 'navigate').mockResolvedValue(true);
    TestBed.tick();
    httpMock.expectOne(LIST_URL).flush(aPage(items));
    await fixture.whenStable();
    fixture.detectChanges();
    return { fixture, httpMock, element: fixture.nativeElement as HTMLElement };
  }

  /**
   * Lets the dialog's save finish and the page ask for the list again. Not whenStable(), which
   * would wait for that request, still unanswered.
   */
  async function settle(): Promise<void> {
    await new Promise((resolve) => setTimeout(resolve));
    TestBed.tick();
  }

  /** Types into a field of the open dialog. */
  function fill(label: string, value: string): void {
    const field = document.querySelector<HTMLInputElement | HTMLTextAreaElement>(
      `[id="${label}"]`,
    )!;
    field.value = value;
    field.dispatchEvent(new Event('input'));
  }

  it('lists the projects without actions for read-only users', async () => {
    const { element } = await setup([Permission.ProjectsRead]);

    expect(element.querySelector('table[aria-label="Projects"]')?.textContent).toContain('Garden');
    expect(button(element, 'New project')).toBeUndefined();
    expect(button(element, 'Actions for Garden')).toBeUndefined();
  });

  it('creates a project in the dialog, then reloads the list', async () => {
    const { fixture, httpMock, element } = await setup([
      Permission.ProjectsRead,
      Permission.ProjectsWrite,
    ]);

    button(element, 'New project')!.click();
    await fixture.whenStable();
    fill('project-name', '  Orchard ');
    button(dialog('New project')!, 'Create project')!.click();
    const create = httpMock.expectOne('api/v1/projects');
    expect(create.request.body).toEqual({ name: 'Orchard', description: null, archived: false });
    create.flush(aProject(8, 'Orchard'));
    await settle();
    httpMock.expectOne(LIST_URL).flush(aPage([aProject(7, 'Garden'), aProject(8, 'Orchard')]));
    await fixture.whenStable();
    fixture.detectChanges();

    expect(dialog('New project')).toBeUndefined();
    expect(element.textContent).toContain('Orchard');
    expect(toastTitles()).toEqual(['Saved Orchard']);
  });

  it('sends the version it edited, and shows the API field errors in place', async () => {
    const { fixture, httpMock, element } = await setup(
      [Permission.ProjectsRead, Permission.ProjectsWrite],
      [aProject(7, 'Garden', 4)],
    );

    (await rowAction(element, 'Garden', 'Edit'))!.click();
    await fixture.whenStable();
    fill('project-name', 'Kitchen garden');
    button(dialog('Edit project')!, 'Save')!.click();
    const update = httpMock.expectOne('api/v1/projects/7');
    expect(update.request.body).toEqual({
      name: 'Kitchen garden',
      description: null,
      archived: false,
      version: 4,
    });
    update.flush(
      { status: 422, errors: { name: ['Name "Kitchen garden" has already been taken.'] } },
      { status: 422, statusText: 'Unprocessable Entity' },
    );
    await fixture.whenStable();
    fixture.detectChanges();

    expect(dialog('Edit project')?.textContent).toContain(
      'Name "Kitchen garden" has already been taken.',
    );
  });

  it('archives a project with the checkbox', async () => {
    const { fixture, httpMock, element } = await setup([
      Permission.ProjectsRead,
      Permission.ProjectsWrite,
    ]);

    (await rowAction(element, 'Garden', 'Edit'))!.click();
    await fixture.whenStable();
    document.querySelector<HTMLButtonElement>('#project-archived')!.click();
    button(dialog('Edit project')!, 'Save')!.click();

    expect(httpMock.expectOne('api/v1/projects/7').request.body).toMatchObject({ archived: true });
  });

  it('says when the project changed elsewhere, and reloads the list', async () => {
    const { fixture, httpMock, element } = await setup([
      Permission.ProjectsRead,
      Permission.ProjectsWrite,
    ]);

    (await rowAction(element, 'Garden', 'Edit'))!.click();
    await fixture.whenStable();
    button(dialog('Edit project')!, 'Save')!.click();
    httpMock
      .expectOne('api/v1/projects/7')
      .flush(
        { name: 'Conflict', message: 'Someone else changed this record.', code: 0, status: 409 },
        { status: 409, statusText: 'Conflict' },
      );
    await settle();
    httpMock.expectOne(LIST_URL).flush(aPage([aProject(7, 'Garden', 1)]));
    fixture.detectChanges();

    expect(dialog('Edit project')?.textContent).toContain('Someone else changed this record.');
  });

  it('deletes a project once confirmed', async () => {
    const { fixture, httpMock, element } = await setup([
      Permission.ProjectsRead,
      Permission.ProjectsWrite,
    ]);

    (await rowAction(element, 'Garden', 'Delete'))!.click();
    await fixture.whenStable();
    button(dialog('Delete Garden?')!, 'Delete')!.click();
    httpMock.expectOne('api/v1/projects/7').flush(null, { status: 204, statusText: 'No Content' });
    TestBed.tick();
    httpMock.expectOne(LIST_URL).flush(aPage([]));
    await fixture.whenStable();
    fixture.detectChanges();

    expect(element.textContent).toContain('No projects yet.');
    expect(toastTitles()).toEqual(['Deleted Garden']);
  });
});
```

```bash
docker compose exec frontend npm test
```

## 9. Check everything

```bash
docker compose exec api composer check        # validate, style, PHPStan, Rector
docker compose exec api composer test
docker compose exec frontend npm run lint
docker compose exec frontend npm run format:check   # npm run format fixes it
docker compose exec frontend npm test
docker compose exec frontend npm run build
```

These are what CI runs (`.github/workflows/README.md`). Commit on a `feature/<name>` branch, in Conventional Commits (`feat(projects): ...`), and open the PR into `develop`.

## Going further

- **An ordered list** (a project's tasks): a `position` column (`$this->positionColumn()` and `$this->addPositionConstraint(...)` in the migration), `PositionBehavior` with the parent's id as its group, `position` in the model's rules, and `transactions()` returning `OP_ALL` (the behavior locks the group until the transaction ends). Clients reorder with `PATCH {"position": n}`.
- **Keeping deleted rows** (other rows point at a project): a `deleted_at` timestamptz column (and any unique index made partial, `WHERE deleted_at IS NULL`), `SoftDeleteBehavior` on the model with `delete()` returning `$this->softDelete() ? 1 : false`, and a `ProjectQuery` with `SoftDeleteQueryBehavior` returned by `find()`. `DELETE` then soft-deletes. `ProjectSearch::query()` adds `notDeleted()`, or `deleted()` when `?deleted=true`. For restoring, register `RestoreAction::NAME` in the controller's `actions()` (with its `findModel` and `checkAccess`), add `'restore' => [RestoreAction::NAME]` to `getPermissionActions()`, a `projects:restore` permission, and the route `POST api/v1/projects/<id:\d+>/restore`. `User` and the tests' `TestFlag` and `TestFlagsController` are the examples ([ADR 018](adr/018-behaviors-and-soft-delete.md)).
- **Copying** ("duplicate this project with its tasks"): `CloneableBehavior` on the model, listing the relations to copy (and in `excludedAttributes` any column the copy shouldn't keep, such as a task's `position`), and `$project->cloneActiveRecord([...])` from a service or an action of your own.

The [backend README](../backend/README.md#copying-and-ordering-records) has the details.
