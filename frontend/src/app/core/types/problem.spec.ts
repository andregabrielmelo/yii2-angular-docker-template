import { HttpErrorResponse } from '@angular/common/http';
import { problemMessage, readProblem } from './problem';

const failure = (status: number, body: unknown) =>
  new HttpErrorResponse({ status, statusText: 'Failed', error: body });

describe('readProblem', () => {
  it('reads problem details', () => {
    const problem = readProblem(
      failure(409, {
        type: 'about:blank',
        title: 'Conflict',
        status: 409,
        detail: 'Someone else changed this record.',
        code: 'conflict',
        requestId: 'abc123',
      }),
    );

    expect(problem).toEqual({
      status: 409,
      code: 'conflict',
      title: 'Conflict',
      detail: 'Someone else changed this record.',
      errors: {},
      requestId: 'abc123',
    });
  });

  it("reads a validation problem's messages by field", () => {
    const problem = readProblem(
      failure(422, {
        title: 'Unprocessable entity',
        code: 'validation_failed',
        errors: { name: ['Required.', 'Too short.'], current_password: ['Incorrect.'] },
      }),
    );

    expect(problem.code).toBe('validation_failed');
    expect(problem.errors).toEqual({
      name: ['Required.', 'Too short.'],
      current_password: ['Incorrect.'],
    });
  });

  it('leaves out members of the wrong type', () => {
    const problem = readProblem(
      failure(422, {
        title: 42,
        detail: { text: 'no' },
        code: ['validation_failed'],
        errors: { name: 'Required.', age: [1, 'Too old.'] },
        requestId: 7,
      }),
    );

    expect(problem).toEqual({
      status: 422,
      code: null,
      title: null,
      detail: null,
      errors: { age: ['Too old.'] },
      requestId: null,
    });
  });

  it('gives just the status for a body that is not an error body', () => {
    expect(readProblem(failure(502, '<html>Bad gateway</html>'))).toEqual({
      status: 502,
      code: null,
      title: null,
      detail: null,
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
    expect(problemMessage(failure(403, { detail: 'Only admins can.' }), 'Could not.')).toBe(
      'Only admins can.',
    );
  });

  it('falls back to the message written where the request is made', () => {
    expect(problemMessage(failure(500, null), 'Could not save.')).toBe('Could not save.');
    expect(problemMessage(failure(404, { detail: '   ' }), 'Could not save.')).toBe(
      'Could not save.',
    );
  });
});
