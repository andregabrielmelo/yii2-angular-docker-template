import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { Router } from '@angular/router';
import { firstValueFrom, of } from 'rxjs';
import { vi } from 'vitest';
import { AuthService, SESSION_CHANNEL } from './auth-service';
import type { CurrentUser } from './current-user-service';
import { CurrentUserService } from './current-user-service';

const ada = {
  id: 1,
  name: 'Ada',
  email: 'ada@example.com',
  permissions: [],
} as unknown as CurrentUser;

const tokens = (accessToken: string, expiresIn = 900) => ({
  access_token: accessToken,
  token_type: 'Bearer',
  expires_in: expiresIn,
});

describe('AuthService', () => {
  let service: AuthService;
  let httpMock: HttpTestingController;
  const navigate = vi.fn();
  const clear = vi.fn();
  const load = vi.fn();

  beforeEach(() => {
    navigate.mockReset().mockResolvedValue(true);
    clear.mockReset();
    load.mockReset().mockReturnValue(of(ada));
    TestBed.configureTestingModule({
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        { provide: Router, useValue: { navigate } },
        { provide: CurrentUserService, useValue: { clear, load } },
      ],
    });
    service = TestBed.inject(AuthService);
    httpMock = TestBed.inject(HttpTestingController);
  });

  afterEach(() => httpMock.verify());

  async function signIn(accessToken = 'first'): Promise<void> {
    const done = firstValueFrom(service.login('ada@example.com', 'secret'));
    httpMock.expectOne('api/auth/login').flush(tokens(accessToken));
    await done;
  }

  it('login() keeps the access token in memory and forgets the old profile', async () => {
    const done = firstValueFrom(service.login('ada@example.com', 'secret'));
    const login = httpMock.expectOne('api/auth/login');
    expect(login.request.method).toBe('POST');
    expect(login.request.body).toEqual({ email: 'ada@example.com', password: 'secret' });
    login.flush(tokens('first'));
    await done;

    expect(service.accessToken()).toBe('first');
    expect(service.hasToken()).toBe(true);
    expect(clear).toHaveBeenCalled();
  });

  it('login() keeps nothing when the API refuses', async () => {
    const done = firstValueFrom(service.login('ada@example.com', 'wrong'));
    httpMock
      .expectOne('api/auth/login')
      .flush({ code: 'invalid_credentials' }, { status: 401, statusText: 'Unauthorized' });

    await expect(done).rejects.toBeTruthy();
    expect(service.accessToken()).toBeNull();
  });

  it('refresh() makes one request for every caller, with a JSON body, and keeps the new token', async () => {
    const first = firstValueFrom(service.refresh());
    const second = firstValueFrom(service.refresh());

    const refresh = httpMock.expectOne('api/auth/refresh');
    expect(refresh.request.method).toBe('POST');
    expect(refresh.request.body).toEqual({});
    refresh.flush(tokens('refreshed'));

    expect(await first).toBe(true);
    expect(await second).toBe(true);
    expect(service.accessToken()).toBe('refreshed');
  });

  it('refresh() forgets the session when the API answers 401', async () => {
    await signIn();
    clear.mockReset();

    const refreshed = firstValueFrom(service.refresh());
    httpMock
      .expectOne('api/auth/refresh')
      .flush({ code: 'session_expired' }, { status: 401, statusText: 'Unauthorized' });

    expect(await refreshed).toBe(false);
    expect(service.accessToken()).toBeNull();
    expect(clear).toHaveBeenCalled();
  });

  it("refresh() keeps the session when the API can't be reached", async () => {
    await signIn();

    const refreshed = firstValueFrom(service.refresh());
    httpMock.expectOne('api/auth/refresh').error(new ProgressEvent('error'));

    expect(await refreshed).toBe(false);
    expect(service.accessToken()).toBe('first');
  });

  it('refresh() asks again once the last request has finished', async () => {
    const first = firstValueFrom(service.refresh());
    httpMock.expectOne('api/auth/refresh').flush(tokens('one'));
    await first;

    const second = firstValueFrom(service.refresh());
    httpMock.expectOne('api/auth/refresh').flush(tokens('two'));
    await second;

    expect(service.accessToken()).toBe('two');
  });

  it("isExpiringSoon() is true in the token's last minute", async () => {
    expect(service.isExpiringSoon()).toBe(false);
    await signIn();

    expect(service.isExpiringSoon()).toBe(false);
    expect(service.isExpiringSoon(Date.now() + 830_000)).toBe(false);
    expect(service.isExpiringSoon(Date.now() + 850_000)).toBe(true);
  });

  it('ensureSession() refreshes a tab without a token, then loads who is signed in', async () => {
    const signedIn = firstValueFrom(service.ensureSession());
    httpMock.expectOne('api/auth/refresh').flush(tokens('restored'));

    expect(await signedIn).toBe(true);
    expect(load).toHaveBeenCalled();
  });

  it('ensureSession() is false without a session, and asks nothing more', async () => {
    const signedIn = firstValueFrom(service.ensureSession());
    httpMock.expectOne('api/auth/refresh').flush(null, { status: 401, statusText: 'Unauthorized' });

    expect(await signedIn).toBe(false);
    expect(load).not.toHaveBeenCalled();
  });

  it('ensureSession() uses the token it has', async () => {
    await signIn();

    expect(await firstValueFrom(service.ensureSession())).toBe(true);
    httpMock.expectNone('api/auth/refresh');
  });

  it("changePassword() sends the API's field names and keeps the new token", async () => {
    await signIn();

    const done = firstValueFrom(service.changePassword('old secret', 'new secret'));
    const change = httpMock.expectOne('api/auth/change-password');
    expect(change.request.body).toEqual({ current_password: 'old secret', password: 'new secret' });
    change.flush(tokens('after-change'));
    await done;

    expect(service.accessToken()).toBe('after-change');
  });

  it('logout() forgets the session and goes to sign in, even when the request fails', async () => {
    await signIn();

    service.logout();
    httpMock
      .expectOne('api/auth/logout')
      .flush(null, { status: 500, statusText: 'Internal Server Error' });

    expect(service.accessToken()).toBeNull();
    expect(navigate).toHaveBeenCalledWith(['/auth/login']);
  });

  it.runIf(typeof BroadcastChannel !== 'undefined')('signs out when another tab does', async () => {
    await signIn();
    navigate.mockClear();

    const otherTab = new BroadcastChannel(SESSION_CHANNEL);
    otherTab.postMessage('signed-out');
    await vi.waitFor(() => expect(service.accessToken()).toBeNull());
    otherTab.close();

    expect(navigate).toHaveBeenCalledWith(['/auth/login']);
  });
});
