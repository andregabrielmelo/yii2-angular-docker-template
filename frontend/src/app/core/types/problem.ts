import { HttpErrorResponse } from '@angular/common/http';

/**
 * The codes the API gives errors a client must tell apart from others with the same status
 * (`app\core\exceptions\ErrorCode`). Every other error has code 0.
 */
export const ErrorCode = {
  EmailNotConfirmed: 1,
  ValidationFailed: 2,
} as const;

/**
 * An API error, read from its body: the API answers every error in Yii's shape
 * (`{name, message, code, status}`, ADR 011), with a `code` for programs, a `message` for people
 * (in the request's language), and on 422 the `errors` map, field name to messages.
 */
export interface Problem {
  /** The HTTP status; 0 when no response arrived (offline, a network error, not an HTTP error). */
  status: number;
  /** An `ErrorCode` for programs; 0 for errors without one, null when the body had none. */
  code: number | null;
  /** The status's name (`Not Found`); null if none. */
  name: string | null;
  /** The message for people, written by the API; null when it sent none. */
  message: string | null;
  /** The messages by snake_case request field, on a 422. */
  errors: Readonly<Record<string, readonly string[]>>;
  /** The request's id (the X-Request-ID header), also in the API's logs: worth showing with an unexpected error. */
  requestId: string | null;
}

/** The members of the error body this reads (Yii's error shape, ADR 011). */
interface ErrorBody {
  name?: string;
  message?: string;
  code?: number;
  errors?: Record<string, string[]>;
}

const textOrNull = (value: unknown): string | null =>
  typeof value === 'string' && value.trim() !== '' ? value : null;

const integerOrNull = (value: unknown): number | null =>
  typeof value === 'number' && Number.isInteger(value) ? value : null;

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
 * wrong type, or missing, is left out, and a body that isn't an error body at all (a proxy's HTML
 * page, an empty body) gives just the status.
 */
export function readProblem(error: unknown): Problem {
  if (!(error instanceof HttpErrorResponse)) {
    return { status: 0, code: null, name: null, message: null, errors: {}, requestId: null };
  }
  const body: ErrorBody =
    typeof error.error === 'object' && error.error !== null ? (error.error as ErrorBody) : {};
  return {
    status: error.status,
    code: integerOrNull(body.code),
    name: textOrNull(body.name),
    message: textOrNull(body.message),
    errors: errorsOf(body.errors),
    requestId: textOrNull(error.headers.get('X-Request-ID')),
  };
}

/**
 * What to tell the person about a failed request: the API's own message, or the fallback written
 * where the request is made, which says what didn't work ("Could not save the profile.").
 * Status codes and `code` decide what the page does next; the API decides what it says.
 */
export function problemMessage(error: unknown, fallback: string): string {
  return readProblem(error).message ?? fallback;
}
