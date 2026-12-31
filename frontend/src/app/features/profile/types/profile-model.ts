import type { CurrentUser } from '../../../core/types/user';

/** PATCH /api/v1/users/me. */
export interface UpdateProfileRequest {
  name?: string;
}

export type UpdateProfileResponse = CurrentUser;
