import { TestBed } from '@angular/core/testing';
import { HttpClient, provideHttpClient, withInterceptors } from '@angular/common/http';
import type { HttpErrorResponse } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { Router } from '@angular/router';
import { Subject } from 'rxjs';
import { vi } from 'vitest';
import { authInterceptor } from './auth-interceptor';
import { AuthService } from '../services/auth-service';

/** An AuthService whose token and refresh the test controls. */
class FakeAuth {
  token: string | null = 'old';
  expiringSoon = false;
  refreshes = new Subject<boolean>();
  readonly clearSession = vi.fn(() => (this.token = null));
  readonly refresh = vi.fn(() => this.refreshes);
  hasToken = () => this.token !== null;
  accessToken = () => this.token;
  isExpiringSoon = () => this.expiringSoon;

  /** Ends the refresh in flight: with a new token, or without (the session is over). */
  finishRefresh(token: string | null): void {
    if (token !== null) {
      this.token = token;
    }
    this.refreshes.next(token !== null);
    this.refreshes.complete();
    this.refreshes = new Subject<boolean>();
  }
}

const unauthorized = { status: 401, statusText: 'Unauthorized' };

describe('authInterceptor', () => {
  let http: HttpClient;
  let httpMock: HttpTestingController;
  let auth: FakeAuth;
  const navigate = vi.fn();

  beforeEach(() => {
    auth = new FakeAuth();
    navigate.mockReset();
    TestBed.configureTestingModule({
      providers: [
        provideHttpClient(withInterceptors([authInterceptor])),
        provideHttpClientTesting(),
        { provide: AuthService, useValue: auth },
        { provide: Router, useValue: { url: '/users', navigate } },
      ],
    });
    http = TestBed.inject(HttpClient);
    httpMock = TestBed.inject(HttpTestingController);
  });

  afterEach(() => httpMock.verify());

  const authorization = (url: string) =>
    httpMock.expectOne(url).request.headers.get('Authorization');

  it('sends the access token to the API', () => {
    http.get('api/users/me').subscribe();

    const request = httpMock.expectOne('api/users/me');
    expect(request.request.headers.get('Authorization')).toBe('Bearer old');
    request.flush({});
  });

  it('sends no token anywhere else, nor to the public auth endpoints', () => {
    http.get('assets/config.json').subscribe();
    http.post('api/auth/login', {}).subscribe();
    http.post('api/auth/refresh', {}).subscribe();

    expect(authorization('assets/config.json')).toBeNull();
    expect(authorization('api/auth/login')).toBeNull();
    expect(authorization('api/auth/refresh')).toBeNull();
  });

  it('sends the token to change-password, which needs one', () => {
    http.post('api/auth/change-password', {}).subscribe();

    expect(authorization('api/auth/change-password')).toBe('Bearer old');
  });

  it('refreshes a token in its last minute before sending the request', () => {
    auth.expiringSoon = true;
    http.get('api/users').subscribe();

    httpMock.expectNone('api/users');
    auth.finishRefresh('new');

    expect(authorization('api/users')).toBe('Bearer new');
  });

  it('on a 401, refreshes once and retries with the new token', () => {
    let body: unknown;
    http.get('api/users').subscribe((response) => (body = response));

    httpMock.expectOne('api/users').flush(null, unauthorized);
    expect(auth.refresh).toHaveBeenCalledTimes(1);
    auth.finishRefresh('new');

    const retry = httpMock.expectOne('api/users');
    expect(retry.request.headers.get('Authorization')).toBe('Bearer new');
    retry.flush({ items: [] });
    expect(body).toEqual({ items: [] });
  });

  it('sends the user to sign in when the refresh fails too, and passes the error on', () => {
    let status: number | undefined;
    http
      .get('api/users')
      .subscribe({ error: (error: HttpErrorResponse) => (status = error.status) });

    httpMock.expectOne('api/users').flush(null, unauthorized);
    auth.finishRefresh(null);

    expect(status).toBe(401);
    expect(auth.clearSession).toHaveBeenCalled();
    expect(navigate).toHaveBeenCalledWith(['/auth/login'], {
      queryParams: { returnUrl: '/users' },
    });
  });

  it('leaves a 401 alone when there was no session (the guard handles that)', () => {
    auth.token = null;
    http.get('api/users/me').subscribe({ error: () => undefined });

    httpMock.expectOne('api/users/me').flush(null, unauthorized);

    expect(auth.refresh).not.toHaveBeenCalled();
    expect(navigate).not.toHaveBeenCalled();
  });

  it('leaves other errors and the public auth endpoints alone', () => {
    http.get('api/users').subscribe({ error: () => undefined });
    http.post('api/auth/login', {}).subscribe({ error: () => undefined });

    httpMock.expectOne('api/users').flush(null, { status: 403, statusText: 'Forbidden' });
    httpMock.expectOne('api/auth/login').flush(null, unauthorized);

    expect(auth.refresh).not.toHaveBeenCalled();
    expect(navigate).not.toHaveBeenCalled();
  });
});
