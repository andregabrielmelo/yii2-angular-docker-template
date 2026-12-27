import type { CurrentUser } from '../../../core/types/user';

/** PATCH /api/users/me. */
export interface UpdateProfileRequest {
  name?: string;
  /** The version read: a stale one is a 409. */
  version?: number;
}

export type UpdateProfileResponse = CurrentUser;
