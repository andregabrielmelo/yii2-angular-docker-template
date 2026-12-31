import type { User } from '../../../core/types/user';

// Shapes returned by the API's /api/v1/users endpoints.
export type UserRow = User;

/** A page of users: GET /api/v1/users. */
export interface UserPage {
  items: User[];
  _meta: {
    totalCount: number;
    pageCount: number;
    /** From 1. */
    currentPage: number;
    perPage: number;
  };
}
