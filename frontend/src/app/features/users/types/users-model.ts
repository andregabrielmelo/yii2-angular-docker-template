import type { User } from '../../../core/types/user';

// Shapes returned by the API's /api/users endpoints.
export type UserRow = User;

/** A page of users: GET /api/users. */
export interface UserPage {
  items: User[];
  total: number;
  _meta: {
    totalCount: number;
    pageCount: number;
    /** From 1. */
    currentPage: number;
    perPage: number;
  };
}
