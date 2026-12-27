// The API's user, as app\core\models\User::fields() returns it. Written by hand: keep it in step
// with the backend (ADR 009).

export type UserStatus = 'inactive' | 'active' | 'disabled';

/** app\core\enums\Role. */
export type Role = 'admin' | 'user';

/** A user account. `roles` and `permissions` come with `?expand=roles,permissions`. */
export interface User {
  id: number;
  email: string;
  name: string;
  status: UserStatus;
  /** ISO 8601. */
  last_login_at: string | null;
  /** Send it back on update to catch conflicting changes (409). */
  version: number;
  created_at: string;
  updated_at: string;
  created_by: number | null;
  updated_by: number | null;
  roles?: Role[];
  permissions?: string[];
}

/** GET /api/users/me: the user, with their roles and permissions always present. */
export type CurrentUser = User & Required<Pick<User, 'roles' | 'permissions'>>;
