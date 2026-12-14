import { inject } from '@angular/core';
import type { HttpEvent, HttpInterceptorFn, HttpRequest } from '@angular/common/http';
import { HttpErrorResponse, HttpStatusCode } from '@angular/common/http';
import { Router } from '@angular/router';
import type { Observable } from 'rxjs';
import { catchError, of, switchMap, throwError } from 'rxjs';
import { API_BASE, AUTH_PATH } from '../constants/api-paths';
import { AuthService } from '../services/auth-service';

/** The auth endpoints that take no access token: their errors are the caller's to handle. */
const PUBLIC_AUTH_ACTIONS = [
  'register',
  'confirm-email',
  'resend-confirmation',
  'login',
  'refresh',
  'logout',
  'forgot-password',
  'reset-password',
];

function relativePath(url: string): string {
  return url.startsWith('/') ? url.slice(1) : url;
}

function needsToken(path: string): boolean {
  if (!path.startsWith(`${API_BASE}/`)) {
    return false;
  }
  return !PUBLIC_AUTH_ACTIONS.some((action) => path.startsWith(`${AUTH_PATH}/${action}`));
}

/**
 * Sends the access token with every API request that needs one, refreshing it first when it's in
 * its last minute. A 401 means the token expired or the session ended: it refreshes once and
 * retries; if that fails too, the session is over, so it forgets the user and sends them to sign
 * in, back to where they were afterwards.
 */
export const authInterceptor: HttpInterceptorFn = (request, next) => {
  if (!needsToken(relativePath(request.url))) {
    return next(request);
  }

  const authService = inject(AuthService);
  const router = inject(Router);
  const hadToken = authService.hasToken();

  const send = (): Observable<HttpEvent<unknown>> => next(withToken(request, authService));
  const ready = authService.isExpiringSoon() ? authService.refresh() : of(true);

  return ready.pipe(
    switchMap(() => send()),
    catchError((error: unknown) => {
      if (
        !(error instanceof HttpErrorResponse) ||
        error.status !== HttpStatusCode.Unauthorized.valueOf() ||
        !hadToken
      ) {
        return throwError(() => error);
      }
      return authService.refresh().pipe(
        switchMap((refreshed) => {
          if (refreshed) {
            return send();
          }
          authService.clearSession();
          void router.navigate(['/auth/login'], { queryParams: { returnUrl: router.url } });
          return throwError(() => error);
        }),
      );
    }),
  );
};

function withToken(request: HttpRequest<unknown>, authService: AuthService): HttpRequest<unknown> {
  const token = authService.accessToken();
  return token === null
    ? request
    : request.clone({ setHeaders: { Authorization: `Bearer ${token}` } });
}
