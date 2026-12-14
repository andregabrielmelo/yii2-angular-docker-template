import { inject } from '@angular/core';
import type { CanActivateFn } from '@angular/router';
import { Router } from '@angular/router';
import { map } from 'rxjs';
import { AuthService } from '../services/auth-service';

/**
 * Lets signed-in users through: this tab has an access token (or gets one from the refresh cookie)
 * and the API answers GET /api/users/me; anyone else goes to sign in, and comes back afterwards.
 */
export const authGuard: CanActivateFn = (_route, state) => {
  const authService = inject(AuthService);
  const router = inject(Router);

  return authService
    .ensureSession()
    .pipe(
      map((signedIn: boolean) =>
        signedIn
          ? true
          : router.createUrlTree(['/auth/login'], { queryParams: { returnUrl: state.url } }),
      ),
    );
};
