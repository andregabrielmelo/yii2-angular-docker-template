import type { User } from '../../../core/types/user';
import type { Page } from '../../../shared/types/page';

// Shapes returned by the API's /api/users endpoints.
export type UserRow = User;

/** A page of users: GET /api/users. */
export type UserPage = Page<User>;
