import { HttpErrorResponse } from '@angular/common/http';
import type { ApiSchema } from './api-schema';

/**
 * An API error, read from its body: the API answers every error with RFC 9457 problem details
 * (`application/problem+json`, the `ProblemDetails` schema), with a stable `code` for programs,
 * a `detail` for people (in the request's language), and on 422 the `errors` map, field name to
 * messages.
 */
export interface Problem {
  /** The HTTP status; 0 when no response arrived (offline, a network error, not an HTTP error). */
  status: number;
  /** What went wrong, for programs (`invalid_credentials`, `validation_failed`...); null if none. */
  code: string | null;
  title: string | null;
  /** The message for people, written by the API; null when it sent none. */
  detail: string | null;
  /** The messages by snake_case request field, on a 422. */
  errors: Readonly<Record<string, readonly string[]>>;
  /** The request's id, also in the API's logs: worth showing with an unexpected error. */
  requestId: string | null;
}

/** The members of the error body this reads, as the API's contract declares them. */
type ErrorBody = Partial<
  Pick<ApiSchema<'ProblemDetails'>, 'code' | 'title' | 'detail' | 'errors' | 'requestId'>
>;

const textOrNull = (value: unknown): string | null =>
  typeof value === 'string' && value.trim() !== '' ? value : null;

/** The `errors` map, keeping only the fields whose value is a list of strings. */
function errorsOf(value: unknown): Record<string, readonly string[]> {
  if (typeof value !== 'object' || value === null || Array.isArray(value)) {
    return {};
  }
  const errors: Record<string, readonly string[]> = {};
  for (const [field, messages] of Object.entries(value)) {
    if (Array.isArray(messages)) {
      const texts = messages.filter((message): message is string => typeof message === 'string');
      if (texts.length > 0) {
        errors[field] = texts;
      }
    }
  }
  return errors;
}

/**
 * Reads the API's error from anything a request can fail with. It never throws: a member of the
 * wrong type, or missing, is left out (as RFC 9457 asks clients to do), and a body that isn't
 * an error body at all (a proxy's HTML page, an empty body) gives just the status.
 */
export function readProblem(error: unknown): Problem {
  if (!(error instanceof HttpErrorResponse)) {
    return { status: 0, code: null, title: null, detail: null, errors: {}, requestId: null };
  }
  const body: ErrorBody =
    typeof error.error === 'object' && error.error !== null ? (error.error as ErrorBody) : {};
  return {
    status: error.status,
    code: textOrNull(body.code),
    title: textOrNull(body.title),
    detail: textOrNull(body.detail),
    errors: errorsOf(body.errors),
    requestId: textOrNull(body.requestId),
  };
}

/**
 * What to tell the person about a failed request: the API's own message, or the fallback written
 * where the request is made, which says what didn't work ("Could not save the profile.").
 * Status codes and `code` decide what the page does next; the API decides what it says.
 */
export function problemMessage(error: unknown, fallback: string): string {
  return readProblem(error).detail ?? fallback;
}
