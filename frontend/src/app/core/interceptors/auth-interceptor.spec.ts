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
    http.get('api/v1/users/me').subscribe();

    const request = httpMock.expectOne('api/v1/users/me');
    expect(request.request.headers.get('Authorization')).toBe('Bearer old');
    request.flush({});
  });

  it('sends no token anywhere else, nor to the public auth endpoints', () => {
    http.get('assets/config.json').subscribe();
    http.post('api/v1/auth/login', {}).subscribe();

    expect(authorization('assets/config.json')).toBeNull();
    expect(authorization('api/v1/auth/login')).toBeNull();
  });

  it('sends the token to refresh and change-password, which need one', () => {
    http.post('api/v1/auth/refresh', {}).subscribe();
    http.post('api/v1/auth/change-password', {}).subscribe();

    expect(authorization('api/v1/auth/refresh')).toBe('Bearer old');
    expect(authorization('api/v1/auth/change-password')).toBe('Bearer old');
  });

  it('refreshes a token in its last hour before sending the request', () => {
    auth.expiringSoon = true;
    http.get('api/v1/users').subscribe();

    httpMock.expectNone('api/v1/users');
    auth.finishRefresh('new');

    expect(authorization('api/v1/users')).toBe('Bearer new');
  });

  it("doesn't wait on a refresh to send the refresh itself", () => {
    auth.expiringSoon = true;
    http.post('api/v1/auth/refresh', {}).subscribe();

    expect(auth.refresh).not.toHaveBeenCalled();
    expect(authorization('api/v1/auth/refresh')).toBe('Bearer old');
  });

  it('on a 401, forgets the session, sends the user to sign in, and passes the error on', () => {
    let status: number | undefined;
    http
      .get('api/v1/users')
      .subscribe({ error: (error: HttpErrorResponse) => (status = error.status) });

    httpMock.expectOne('api/v1/users').flush(null, unauthorized);

    expect(status).toBe(401);
    expect(auth.refresh).not.toHaveBeenCalled();
    expect(auth.clearSession).toHaveBeenCalled();
    expect(navigate).toHaveBeenCalledWith(['/auth/login'], {
      queryParams: { returnUrl: '/users' },
    });
  });

  it('leaves a 401 alone when there was no session (the guard handles that)', () => {
    auth.token = null;
    http.get('api/v1/users/me').subscribe({ error: () => undefined });

    httpMock.expectOne('api/v1/users/me').flush(null, unauthorized);

    expect(auth.clearSession).not.toHaveBeenCalled();
    expect(navigate).not.toHaveBeenCalled();
  });

  it('leaves other errors and the public auth endpoints alone', () => {
    http.get('api/v1/users').subscribe({ error: () => undefined });
    http.post('api/v1/auth/login', {}).subscribe({ error: () => undefined });

    httpMock.expectOne('api/v1/users').flush(null, { status: 403, statusText: 'Forbidden' });
    httpMock.expectOne('api/v1/auth/login').flush(null, unauthorized);

    expect(auth.clearSession).not.toHaveBeenCalled();
    expect(navigate).not.toHaveBeenCalled();
  });
});
