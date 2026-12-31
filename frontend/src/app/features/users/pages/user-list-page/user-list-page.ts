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
import { lucideEllipsis, lucideTrash2 } from '@ng-icons/lucide';
import { toast } from '@spartan-ng/brain/sonner';
import type { HlmAlertDialog } from '@spartan-ng/helm/alert-dialog';
import { HlmAlertDialogImports } from '@spartan-ng/helm/alert-dialog';
import { HlmButton } from '@spartan-ng/helm/button';
import { HlmDropdownMenuImports } from '@spartan-ng/helm/dropdown-menu';
import { createColumnHelper, injectTable } from '@tanstack/angular-table';
import { problemMessage } from '../../../../core/types/problem';
import { CurrentUserService } from '../../../../core/services/current-user-service';
import { Permission } from '../../../../core/enums/permissions';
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
import type { UserRow } from '../../types/users-model';
import { UsersService } from '../../services/users-service';

const column = createColumnHelper<DataTableFeatures, UserRow>();

/** The sortable columns and the API's `sort` field for each. */
const SortFieldsByColumn: SortFields = { id: 'id', name: 'name', email: 'email', status: 'status' };

/**
 * User administration. Reaching it requires users:read; deleting requires users:write and is
 * confirmed first (never your own account, which the API refuses too). The API sorts, searches
 * (name and email) and pages the users, and the table's state lives in the URL
 * (`/users?page=2&sort=name&q=ada`, bound by withComponentInputBinding), so reloading, going back
 * or sharing the link keeps it.
 */
@Component({
  selector: 'app-user-list-page',
  imports: [NgIcon, HlmAlertDialogImports, HlmButton, HlmDropdownMenuImports, DataTable],
  providers: [provideIcons({ lucideEllipsis, lucideTrash2 })],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './user-list-page.html',
})
export class UserListPage {
  private readonly usersService = inject(UsersService);
  private readonly currentUser = inject(CurrentUserService);

  readonly page = input(1, { transform: toPage });
  readonly size = input(toPageSize(undefined), { transform: toPageSize });
  readonly sort = input<string | undefined>();
  readonly q = input('', { transform: toSearch });

  private readonly tableQuery = injectTableQuery(
    { page: this.page, size: this.size, sort: this.sort, q: this.q },
    SortFieldsByColumn,
    [{ id: 'id', desc: false }],
  );

  /** The page of users the URL asks for, loaded again whenever it changes. */
  protected readonly users = rxResource({
    params: () => this.tableQuery.query(),
    stream: ({ params }) => this.usersService.list(params),
  });

  private readonly rows = computed(() => (this.users.hasValue() ? this.users.value().items : []));
  /** How many users match, kept while the next page loads so the pager doesn't jump. */
  private readonly totalCount = linkedSignal<number | undefined, number>({
    source: () => (this.users.hasValue() ? this.users.value()._meta.totalCount : undefined),
    computation: (total, previous) => total ?? previous?.value ?? 0,
  });
  protected readonly loadError = computed(() => {
    const error = this.users.error();
    return error === undefined ? null : problemMessage(error, 'Could not load users.');
  });

  protected readonly deleteError = signal<string | null>(null);
  protected readonly canDelete = computed(() =>
    this.currentUser.hasPermission(Permission.UsersWrite),
  );
  /** The signed-in user, whose own row has no delete button. */
  protected readonly myId = computed(() => this.currentUser.profile()?.id ?? null);
  /** The user the delete confirmation is about. */
  protected readonly deleting = signal<UserRow | null>(null);
  private readonly deleteDialog = viewChild.required<HlmAlertDialog>('deleteDialog');

  private readonly actionsCell = viewChild.required<TemplateRef<unknown>>('actionsCell');
  private readonly actionsHeader = viewChild.required<TemplateRef<unknown>>('actionsHeader');

  private readonly readColumns = column.columns([
    // Ascending first, as numbers would otherwise start descending.
    column.accessor('id', {
      header: '#',
      sortFn: 'basic',
      sortDescFirst: false,
      enableGlobalFilter: false,
      meta: { align: 'end' },
    }),
    // The name identifies the user, so it can't be hidden.
    column.accessor('name', { header: 'Name', sortFn: 'text', enableHiding: false }),
    column.accessor('email', { header: 'Email', sortFn: 'text' }),
    column.accessor('status', { header: 'Status', sortFn: 'text', enableGlobalFilter: false }),
  ]);
  private readonly deleteColumns = column.columns([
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
    columns: this.canDelete() ? this.deleteColumns : this.readColumns,
    data: this.rows(),
    getRowId: (user) => String(user.id),
    rowCount: this.totalCount(),
    ...this.tableQuery.tableOptions(),
  }));

  confirmDelete(user: UserRow): void {
    this.deleting.set(user);
    this.deleteDialog().open();
  }

  deleteUser(close: () => void): void {
    const user = this.deleting();
    if (user === null) {
      return;
    }
    this.deleteError.set(null);
    this.usersService.delete(user.id).subscribe({
      next: () => {
        close();
        toast.success(`Deleted ${user.name}`);
        // Reload the page, so the next user moves up into it.
        this.users.reload();
      },
      error: (error: HttpErrorResponse) => {
        close();
        this.deleteError.set(problemMessage(error, `Could not delete ${user.name}.`));
      },
    });
  }
}
