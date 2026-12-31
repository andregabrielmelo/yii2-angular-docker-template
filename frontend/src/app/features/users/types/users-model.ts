import type { User } from '../../../core/types/user';
import type { Page } from '../../../shared/types/page';

// Shapes returned by the API's /api/v1/users endpoints.
export type UserRow = User;

/** A page of users: GET /api/v1/users. */
export type UserPage = Page<User>;
