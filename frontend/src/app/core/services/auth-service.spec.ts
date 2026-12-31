import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { Router } from '@angular/router';
import { firstValueFrom, of } from 'rxjs';
import { vi } from 'vitest';
import { AuthService, TOKEN_STORAGE_KEY } from './auth-service';
import type { CurrentUser } from '../types/user';
import { CurrentUserService } from './current-user-service';

const ada = {
  id: 1,
  name: 'Ada',
  email: 'ada@example.com',
  permissions: [],
} as unknown as CurrentUser;

const tokens = (accessToken: string, expiresIn = 86_400) => ({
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

  function create(): AuthService {
    TestBed.configureTestingModule({
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        { provide: Router, useValue: { navigate } },
        { provide: CurrentUserService, useValue: { clear, load } },
      ],
    });
    httpMock = TestBed.inject(HttpTestingController);
    return TestBed.inject(AuthService);
  }

  const stored = (value: string, expiresAt: number) =>
    localStorage.setItem(TOKEN_STORAGE_KEY, JSON.stringify({ value, expiresAt }));

  beforeEach(() => {
    localStorage.clear();
    navigate.mockReset().mockResolvedValue(true);
    clear.mockReset();
    load.mockReset().mockReturnValue(of(ada));
  });

  afterEach(() => {
    httpMock.verify();
    localStorage.clear();
  });

  async function signIn(accessToken = 'first'): Promise<void> {
    const done = firstValueFrom(service.login('ada@example.com', 'secret'));
    httpMock.expectOne('api/v1/auth/login').flush(tokens(accessToken));
    await done;
  }

  describe('with nothing stored', () => {
    beforeEach(() => (service = create()));

    it('login() keeps the token, in storage too, and forgets the old profile', async () => {
      const done = firstValueFrom(service.login('ada@example.com', 'secret'));
      const login = httpMock.expectOne('api/v1/auth/login');
      expect(login.request.method).toBe('POST');
      expect(login.request.body).toEqual({ email: 'ada@example.com', password: 'secret' });
      login.flush(tokens('first'));
      await done;

      expect(service.accessToken()).toBe('first');
      expect(service.hasToken()).toBe(true);
      expect(JSON.parse(localStorage.getItem(TOKEN_STORAGE_KEY) ?? '{}')).toMatchObject({
        value: 'first',
      });
      expect(clear).toHaveBeenCalled();
    });

    it('login() keeps nothing when the API refuses', async () => {
      const done = firstValueFrom(service.login('ada@example.com', 'wrong'));
      httpMock
        .expectOne('api/v1/auth/login')
        .flush({ code: 0 }, { status: 401, statusText: 'Unauthorized' });

      await expect(done).rejects.toBeTruthy();
      expect(service.accessToken()).toBeNull();
      expect(localStorage.getItem(TOKEN_STORAGE_KEY)).toBeNull();
    });

    it('refresh() asks nothing without a token', async () => {
      expect(await firstValueFrom(service.refresh())).toBe(false);
      httpMock.expectNone('api/v1/auth/refresh');
    });

    it('refresh() makes one request for every caller and keeps the new token', async () => {
      await signIn();
      const first = firstValueFrom(service.refresh());
      const second = firstValueFrom(service.refresh());

      const refresh = httpMock.expectOne('api/v1/auth/refresh');
      expect(refresh.request.method).toBe('POST');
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
        .expectOne('api/v1/auth/refresh')
        .flush({ code: 0 }, { status: 401, statusText: 'Unauthorized' });

      expect(await refreshed).toBe(false);
      expect(service.accessToken()).toBeNull();
      expect(localStorage.getItem(TOKEN_STORAGE_KEY)).toBeNull();
      expect(clear).toHaveBeenCalled();
    });

    it("refresh() keeps the session when the API can't be reached", async () => {
      await signIn();

      const refreshed = firstValueFrom(service.refresh());
      httpMock.expectOne('api/v1/auth/refresh').error(new ProgressEvent('error'));

      expect(await refreshed).toBe(false);
      expect(service.accessToken()).toBe('first');
    });

    it("isExpiringSoon() is true in the token's last hour", async () => {
      expect(service.isExpiringSoon()).toBe(false);
      await signIn();

      expect(service.isExpiringSoon()).toBe(false);
      expect(service.isExpiringSoon(Date.now() + 82_000_000)).toBe(false);
      expect(service.isExpiringSoon(Date.now() + 83_000_000)).toBe(true);
    });

    it('ensureSession() is false without a token, and asks nothing', async () => {
      expect(await firstValueFrom(service.ensureSession())).toBe(false);
      expect(load).not.toHaveBeenCalled();
    });

    it('ensureSession() loads who is signed in', async () => {
      await signIn();

      expect(await firstValueFrom(service.ensureSession())).toBe(true);
      expect(load).toHaveBeenCalled();
    });

    it("changePassword() sends the API's field names and keeps the token", async () => {
      await signIn();

      const done = firstValueFrom(service.changePassword('old secret', 'new secret'), {
        defaultValue: undefined,
      });
      const change = httpMock.expectOne('api/v1/auth/change-password');
      expect(change.request.body).toEqual({
        current_password: 'old secret',
        password: 'new secret',
      });
      change.flush(null, { status: 204, statusText: 'No Content' });
      await done;

      expect(service.accessToken()).toBe('first');
    });

    it('logout() forgets the token, asks the API nothing, and goes to sign in', async () => {
      await signIn();

      service.logout();

      httpMock.expectNone('api/v1/auth/logout');
      expect(service.accessToken()).toBeNull();
      expect(localStorage.getItem(TOKEN_STORAGE_KEY)).toBeNull();
      expect(navigate).toHaveBeenCalledWith(['/auth/login']);
    });

    it('signs out when another tab does', async () => {
      await signIn();
      navigate.mockClear();

      localStorage.removeItem(TOKEN_STORAGE_KEY);
      window.dispatchEvent(new StorageEvent('storage', { key: TOKEN_STORAGE_KEY }));

      expect(service.accessToken()).toBeNull();
      expect(navigate).toHaveBeenCalledWith(['/auth/login']);
    });

    it('takes the token another tab signed in with', () => {
      stored('other-tab', Date.now() + 60_000);
      window.dispatchEvent(new StorageEvent('storage', { key: TOKEN_STORAGE_KEY }));

      expect(service.accessToken()).toBe('other-tab');
      expect(navigate).not.toHaveBeenCalled();
    });
  });

  it('starts with the stored token, so a reload stays signed in', () => {
    stored('kept', Date.now() + 60_000);
    service = create();

    expect(service.accessToken()).toBe('kept');
  });

  it('drops a stored token that has expired, or is not one', () => {
    stored('old', Date.now() - 1);
    service = create();
    expect(service.accessToken()).toBeNull();
    expect(localStorage.getItem(TOKEN_STORAGE_KEY)).toBeNull();

    TestBed.resetTestingModule();
    localStorage.setItem(TOKEN_STORAGE_KEY, 'not json');
    service = create();
    expect(service.accessToken()).toBeNull();
  });
});
