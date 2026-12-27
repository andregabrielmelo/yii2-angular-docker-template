import { DOCUMENT, DestroyRef, Injectable, computed, inject, signal } from '@angular/core';
import { HttpClient, HttpErrorResponse, HttpStatusCode } from '@angular/common/http';
import { Router } from '@angular/router';
import type { Observable } from 'rxjs';
import { catchError, finalize, map, of, shareReplay, tap } from 'rxjs';
import { AUTH_PATH } from '../constants/api-paths';
import { CurrentUserService } from './current-user-service';

/** What login and refresh return (UserService::accessToken() in the API). */
interface AccessTokenResponse {
  /** Send it as `Authorization: Bearer <access_token>`. */
  access_token: string;
  token_type: 'Bearer';
  /** Seconds until the access token expires. */
  expires_in: number;
}

/** The access token and when it stops working (ms since the epoch). */
interface AccessToken {
  value: string;
  expiresAt: number;
}

/** Where the access token is kept, for reloads and the other tabs. */
export const TOKEN_STORAGE_KEY = 'app.auth.token';
/** Trade the access token for a new one this long before it expires (ms). */
export const REFRESH_AHEAD_MS = 3_600_000;

/**
 * The session: one access token (a JWT, 24 hours), the only token there is (ADR 027). It is
 * kept in `localStorage`, so a reload or a new tab is still signed in, and authInterceptor
 * sends it as `Authorization: Bearer`. While the app is used, the token is traded for a new
 * one in its last hour. Signing out forgets it; the API can't revoke it.
 *
 * Tabs share the storage: a `storage` event tells this tab when another signs in or out.
 */
@Injectable({ providedIn: 'root' })
export class AuthService {
  private readonly http = inject(HttpClient);
  private readonly router = inject(Router);
  private readonly currentUser = inject(CurrentUserService);
  private readonly window = inject(DOCUMENT).defaultView;

  private readonly token = signal<AccessToken | null>(this.read());
  private refreshing: Observable<boolean> | null = null;

  /** Whether this tab holds an access token. Who is signed in comes from CurrentUserService. */
  readonly hasToken = computed(() => this.token() !== null);

  constructor() {
    const window = this.window;
    if (window !== null) {
      const onStorage = (event: StorageEvent) => {
        if (event.key === TOKEN_STORAGE_KEY || event.key === null) {
          this.onOtherTab();
        }
      };
      window.addEventListener('storage', onStorage);
      inject(DestroyRef).onDestroy(() => window.removeEventListener('storage', onStorage));
    }
  }

  /** The access token to send, or null when there is none. */
  accessToken(): string | null {
    return this.token()?.value ?? null;
  }

  /** Whether the token is in its last hour: authInterceptor refreshes it first. */
  isExpiringSoon(now: number = Date.now()): boolean {
    const token = this.token();
    return token !== null && token.expiresAt - now < REFRESH_AHEAD_MS;
  }

  login(email: string, password: string): Observable<void> {
    return this.http.post<AccessTokenResponse>(`${AUTH_PATH}/login`, { email, password }).pipe(
      map((response) => {
        this.currentUser.clear();
        this.store(response);
      }),
    );
  }

  /**
   * Creates an account. It doesn't sign in: the API emails a confirmation link, and the account
   * can sign in once it's confirmed.
   */
  register(name: string, email: string, password: string): Observable<void> {
    return this.http.post<void>(`${AUTH_PATH}/register`, { name, email, password });
  }

  /** Changes the password. The token this tab holds keeps working. */
  changePassword(currentPassword: string, password: string): Observable<void> {
    return this.http.post<void>(`${AUTH_PATH}/change-password`, {
      current_password: currentPassword,
      password,
    });
  }

  /**
   * Trades the access token for a new one: true when there is one. One request at a time,
   * however many callers ask. Never fails: a 401 (the token is no longer valid) forgets the
   * session; any other failure keeps it, and answers false.
   */
  refresh(): Observable<boolean> {
    if (this.token() === null) {
      return of(false);
    }
    if (this.refreshing !== null) {
      return this.refreshing;
    }
    const request = this.http.post<AccessTokenResponse>(`${AUTH_PATH}/refresh`, {}).pipe(
      tap((response) => this.store(response)),
      map(() => true),
      catchError((error: unknown) => {
        if (
          error instanceof HttpErrorResponse &&
          error.status === HttpStatusCode.Unauthorized.valueOf()
        ) {
          this.clearSession();
        }
        return of(false);
      }),
      finalize(() => {
        if (this.refreshing === request) {
          this.refreshing = null;
        }
      }),
      shareReplay(1),
    );
    this.refreshing = request;
    return request;
  }

  /** Whether someone is signed in: a token and their profile. */
  ensureSession(): Observable<boolean> {
    return this.token() === null
      ? of(false)
      : this.currentUser.load().pipe(map((profile) => profile !== null));
  }

  /** Signs out: forgets the token, here and in the other tabs, and goes to sign in. */
  logout(): void {
    this.clearSession();
    void this.router.navigate(['/auth/login']);
  }

  /** Forgets the token and everything cached about the user, once the session is gone. */
  clearSession(): void {
    this.token.set(null);
    this.window?.localStorage.removeItem(TOKEN_STORAGE_KEY);
    this.currentUser.clear();
  }

  private store(response: AccessTokenResponse): void {
    const token = {
      value: response.access_token,
      expiresAt: Date.now() + response.expires_in * 1000,
    };
    this.token.set(token);
    this.window?.localStorage.setItem(TOKEN_STORAGE_KEY, JSON.stringify(token));
  }

  /** The stored token, unless it's missing, malformed or expired. */
  private read(): AccessToken | null {
    const stored = this.window?.localStorage.getItem(TOKEN_STORAGE_KEY) ?? null;
    if (stored === null) {
      return null;
    }
    try {
      const token = JSON.parse(stored) as Partial<AccessToken>;
      if (
        typeof token.value === 'string' &&
        typeof token.expiresAt === 'number' &&
        token.expiresAt > Date.now()
      ) {
        return { value: token.value, expiresAt: token.expiresAt };
      }
    } catch {
      // Not JSON: forget it, below.
    }
    this.window?.localStorage.removeItem(TOKEN_STORAGE_KEY);
    return null;
  }

  /**
   * Another tab signed in, refreshed or signed out: take its token (or its absence), and forget
   * the profile, so the next navigation asks again. Signed out there means signed out here.
   */
  private onOtherTab(): void {
    const hadToken = this.token() !== null;
    const next = this.read();
    if (next?.value === this.token()?.value) {
      return;
    }
    this.token.set(next);
    if (next === null || !hadToken) {
      this.currentUser.clear();
    }
    if (next === null && hadToken) {
      void this.router.navigate(['/auth/login']);
    }
  }
}
