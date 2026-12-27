import { inject } from '@angular/core';
import type { HttpInterceptorFn, HttpRequest } from '@angular/common/http';
import { HttpErrorResponse, HttpStatusCode } from '@angular/common/http';
import { Router } from '@angular/router';
import { catchError, of, switchMap, throwError } from 'rxjs';
import { API_BASE, AUTH_PATH } from '../constants/api-paths';
import { AuthService } from '../services/auth-service';

/** The auth endpoints that take no access token: their errors are the caller's to handle. */
const PUBLIC_AUTH_ACTIONS = [
  'register',
  'confirm-email',
  'resend-confirmation',
  'login',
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
 * Sends the access token with every API request that needs one, trading it for a new one first
 * when it's in its last hour. A 401 means the token is no longer valid (expired, or the user
 * was disabled): the session is over, so it forgets the user and sends them to sign in, back to
 * where they were afterwards.
 */
export const authInterceptor: HttpInterceptorFn = (request, next) => {
  const path = relativePath(request.url);
  if (!needsToken(path)) {
    return next(request);
  }

  const authService = inject(AuthService);
  const router = inject(Router);
  const hadToken = authService.hasToken();
  // The refresh request itself goes straight out: it is what the others wait for.
  const isRefresh = path.startsWith(`${AUTH_PATH}/refresh`);
  const ready = !isRefresh && authService.isExpiringSoon() ? authService.refresh() : of(true);

  return ready.pipe(
    switchMap(() => next(withToken(request, authService))),
    catchError((error: unknown) => {
      if (
        error instanceof HttpErrorResponse &&
        error.status === HttpStatusCode.Unauthorized.valueOf() &&
        hadToken
      ) {
        authService.clearSession();
        void router.navigate(['/auth/login'], { queryParams: { returnUrl: router.url } });
      }
      return throwError(() => error);
    }),
  );
};

function withToken(request: HttpRequest<unknown>, authService: AuthService): HttpRequest<unknown> {
  const token = authService.accessToken();
  return token === null
    ? request
    : request.clone({ setHeaders: { Authorization: `Bearer ${token}` } });
}
