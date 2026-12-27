/**
 * API permissions, granted by the user's roles. Mirrors the backend's
 * common\domain\users\Permission. The UI uses these only to show or hide actions; the API
 * enforces every one of them itself.
 */
export const Permission = {
  UsersRead: 'users:read',
  UsersWrite: 'users:write',
} as const;

export type Permission = (typeof Permission)[keyof typeof Permission];
