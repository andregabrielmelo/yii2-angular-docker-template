import type { ApiSchema } from '../../../core/types/api-schema';

// Shapes returned by the API's /api/users endpoints, generated from its OpenAPI description.
export type UserRow = ApiSchema<'User'>;
export type UserPage = ApiSchema<'UserPage'>;
