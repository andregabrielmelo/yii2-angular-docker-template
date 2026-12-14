import type { ApplicationConfig } from '@angular/core';
import { inject, provideAppInitializer, provideBrowserGlobalErrorListeners } from '@angular/core';
import { provideRouter, withComponentInputBinding } from '@angular/router';
import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { provideSpartanHlm } from '@spartan-ng/helm/utils';

import { routes } from './app.routes';
import { authInterceptor } from './core/interceptors/auth-interceptor';
import { AuthService } from './core/services/auth-service';

export const appConfig: ApplicationConfig = {
  providers: [
    provideBrowserGlobalErrorListeners(),
    provideRouter(routes, withComponentInputBinding()),
    // No XSRF configuration: requests carry a bearer token, which a cross-site page can't send,
    // and the refresh cookie is SameSite=Strict on /api/auth, which takes only JSON bodies.
    provideHttpClient(withInterceptors([authInterceptor])),
    // An access token for whoever is signed in when the app starts (the refresh cookie survives
    // a reload; the token, kept in memory, doesn't). A 401 just means no one is.
    provideAppInitializer(() => inject(AuthService).refresh()),
    // Spartan's overlays (dialogs, menus, toasts) stack correctly on Angular 21+.
    provideSpartanHlm(),
  ],
};
