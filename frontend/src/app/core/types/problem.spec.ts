import { HttpErrorResponse, HttpHeaders } from '@angular/common/http';
import { ErrorCode, problemMessage, readProblem } from './problem';

const failure = (status: number, body: unknown, headers?: Record<string, string>) =>
  new HttpErrorResponse({
    status,
    statusText: 'Failed',
    error: body,
    headers: new HttpHeaders(headers),
  });

describe('readProblem', () => {
  it("reads Yii's error shape and the request id header", () => {
    const problem = readProblem(
      failure(
        409,
        { name: 'Conflict', message: 'Someone else changed this record.', code: 0, status: 409 },
        { 'X-Request-ID': 'abc123' },
      ),
    );

    expect(problem).toEqual({
      status: 409,
      code: 0,
      name: 'Conflict',
      message: 'Someone else changed this record.',
      errors: {},
      requestId: 'abc123',
    });
  });

  it("reads a validation error's messages by field", () => {
    const problem = readProblem(
      failure(422, {
        name: 'Unprocessable entity',
        code: ErrorCode.ValidationFailed,
        errors: { name: ['Required.', 'Too short.'], current_password: ['Incorrect.'] },
      }),
    );

    expect(problem.code).toBe(ErrorCode.ValidationFailed);
    expect(problem.errors).toEqual({
      name: ['Required.', 'Too short.'],
      current_password: ['Incorrect.'],
    });
  });

  it('leaves out members of the wrong type', () => {
    const problem = readProblem(
      failure(422, {
        name: 42,
        message: { text: 'no' },
        code: 'validation_failed',
        errors: { name: 'Required.', age: [1, 'Too old.'] },
      }),
    );

    expect(problem).toEqual({
      status: 422,
      code: null,
      name: null,
      message: null,
      errors: { age: ['Too old.'] },
      requestId: null,
    });
  });

  it('gives just the status for a body that is not an error body', () => {
    expect(readProblem(failure(502, '<html>Bad gateway</html>'))).toEqual({
      status: 502,
      code: null,
      name: null,
      message: null,
      errors: {},
      requestId: null,
    });
  });

  it('gives status 0 when nothing came back', () => {
    expect(readProblem(new Error('offline')).status).toBe(0);
    expect(readProblem(failure(0, new ProgressEvent('error'))).status).toBe(0);
  });
});

describe('problemMessage', () => {
  it("shows the API's message", () => {
    expect(problemMessage(failure(403, { message: 'Only admins can.' }), 'Could not.')).toBe(
      'Only admins can.',
    );
  });

  it('falls back to the message written where the request is made', () => {
    expect(problemMessage(failure(500, null), 'Could not save.')).toBe('Could not save.');
    expect(problemMessage(failure(404, { message: '   ' }), 'Could not save.')).toBe(
      'Could not save.',
    );
  });
});
