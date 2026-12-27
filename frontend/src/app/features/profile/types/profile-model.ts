import type { CurrentUser } from '../../../core/types/user';

/** PATCH /api/users/me. */
export interface UpdateProfileRequest {
  name?: string;
}

export type UpdateProfileResponse = CurrentUser;
