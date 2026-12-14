import { DestroyRef, Injectable, computed, inject, signal } from '@angular/core';
import { HttpClient, HttpErrorResponse, HttpStatusCode } from '@angular/common/http';
import { Router } from '@angular/router';
import type { Observable } from 'rxjs';
import { catchError, defer, finalize, from, map, of, shareReplay, switchMap, tap } from 'rxjs';
import { AUTH_PATH } from '../constants/api-paths';
import type { ApiSchema } from '../types/api-schema';
import { CurrentUserService } from './current-user-service';

type AccessTokenResponse = ApiSchema<'AccessTokenResponse'>;

/** The access token and when it stops working (ms since the epoch). */
interface AccessToken {
  value: string;
  expiresAt: number;
}

/** Refresh the access token this long before it expires (ms). */
export const REFRESH_AHEAD_MS = 60_000;
/** The Web Lock that serializes refreshes across this browser's tabs. */
export const REFRESH_LOCK = 'app.auth.refresh';
/** The BroadcastChannel that tells the other tabs about signing in and out. */
export const SESSION_CHANNEL = 'app.auth.session';

type SessionMessage = 'signed-in' | 'signed-out';

/**
 * The session. Signing in returns a short-lived access token (a JWT, 15 minutes), kept here in
 * memory only, never in storage, and sent as `Authorization: Bearer` by authInterceptor. The
 * API also sets the refresh token as an HttpOnly cookie on `/api/auth` that the app never sees;
 * `refresh()` trades it for a new access token (and a new cookie). A reload or a new tab starts
 * without a token, so the app refreshes once at startup (app.config.ts): that restores the
 * session, or finds there is none.
 *
 * Tabs share the cookie, so they share the session: refreshes are serialized across tabs with a
 * Web Lock (two tabs rotating the same cookie at once would look like a stolen token, though
 * the API forgives a reuse within seconds), and a BroadcastChannel tells the other tabs when
 * this one signs in or out.
 */
@Injectable({ providedIn: 'root' })
export class AuthService {
  private readonly http = inject(HttpClient);
  private readonly router = inject(Router);
  private readonly currentUser = inject(CurrentUserService);

  private readonly token = signal<AccessToken | null>(null);
  private refreshing: Observable<boolean> | null = null;
  private readonly channel =
    typeof BroadcastChannel === 'undefined' ? null : new BroadcastChannel(SESSION_CHANNEL);

  /** Whether this tab holds an access token. Who is signed in comes from CurrentUserService. */
  readonly hasToken = computed(() => this.token() !== null);

  constructor() {
    const channel = this.channel;
    if (channel !== null) {
      channel.onmessage = (event: MessageEvent<SessionMessage>) => this.onOtherTab(event.data);
      inject(DestroyRef).onDestroy(() => channel.close());
    }
  }

  /** The access token to send, or null when there is none. */
  accessToken(): string | null {
    return this.token()?.value ?? null;
  }

  /** Whether the token is missing its last minute: authInterceptor refreshes it first. */
  isExpiringSoon(now: number = Date.now()): boolean {
    const token = this.token();
    return token !== null && token.expiresAt - now < REFRESH_AHEAD_MS;
  }

  login(email: string, password: string): Observable<void> {
    return this.http.post<AccessTokenResponse>(`${AUTH_PATH}/login`, { email, password }).pipe(
      map((response) => {
        this.currentUser.clear();
        this.store(response);
        this.tellOtherTabs('signed-in');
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

  /**
   * Changes the password. The API ends every session of the account and returns new tokens for
   * this one, so this tab stays signed in and the others sign out.
   */
  changePassword(currentPassword: string, password: string): Observable<void> {
    return this.http
      .post<AccessTokenResponse>(`${AUTH_PATH}/change-password`, {
        current_password: currentPassword,
        password,
      })
      .pipe(map((response) => this.store(response)));
  }

  /**
   * Trades the refresh cookie for a new access token: true when the session goes on. One request
   * at a time, however many callers ask. Never fails: a 401 (no session, or it ended) forgets
   * the session; any other failure keeps it, and answers false.
   */
  refresh(): Observable<boolean> {
    if (this.refreshing !== null) {
      return this.refreshing;
    }
    const request = defer(() => from(this.underLock(() => this.postRefresh()))).pipe(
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

  /** Whether someone is signed in: a token (refreshed if this tab has none) and their profile. */
  ensureSession(): Observable<boolean> {
    const token = this.token() === null ? this.refresh() : of(true);
    return token.pipe(
      switchMap((hasToken) => (hasToken ? this.currentUser.load() : of(null))),
      map((profile) => profile !== null),
    );
  }

  /**
   * Signs out: the API revokes the refresh token and clears its cookie. The app forgets the
   * session whatever the API answers, so it never presents the user as signed in afterwards.
   */
  logout(): void {
    this.http
      .post<void>(`${AUTH_PATH}/logout`, {})
      .pipe(
        catchError(() => of(null)),
        finalize(() => {
          this.clearSession();
          this.tellOtherTabs('signed-out');
          void this.router.navigate(['/auth/login']);
        }),
      )
      .subscribe();
  }

  /** Forgets the token and everything cached about the user, once the session is gone. */
  clearSession(): void {
    this.token.set(null);
    this.currentUser.clear();
  }

  private store(response: AccessTokenResponse): void {
    this.token.set({
      value: response.access_token,
      expiresAt: Date.now() + response.expires_in * 1000,
    });
  }

  /** The body must be JSON: the API refuses anything else on refresh and logout (CSRF). */
  private postRefresh(): Promise<AccessTokenResponse> {
    return new Promise((resolve, reject) => {
      this.http.post<AccessTokenResponse>(`${AUTH_PATH}/refresh`, {}).subscribe({
        next: resolve,
        error: reject,
      });
    });
  }

  /** Runs `task` holding the refresh lock, when the browser has Web Locks. */
  private underLock<T>(task: () => Promise<T>): Promise<T> {
    // The DOM types say every navigator has locks; jsdom (the specs) and old browsers don't.
    // eslint-disable-next-line @typescript-eslint/no-unnecessary-condition
    const locks = globalThis.navigator?.locks as LockManager | undefined;
    return locks === undefined ? task() : locks.request(REFRESH_LOCK, task);
  }

  private tellOtherTabs(message: SessionMessage): void {
    this.channel?.postMessage(message);
  }

  /**
   * Another tab signed out: this one's token was revoked with the session, so it signs out too.
   * Another tab signed in: forget what this tab knows, so its next navigation asks again (and
   * refreshes, with the cookie the other tab just got).
   */
  private onOtherTab(message: SessionMessage): void {
    const hadSession = this.token() !== null;
    this.clearSession();
    if (message === 'signed-out' && hadSession) {
      void this.router.navigate(['/auth/login']);
    }
  }
}
