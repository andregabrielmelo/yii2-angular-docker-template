import type { ApplicationConfig } from '@angular/core';
import { provideBrowserGlobalErrorListeners } from '@angular/core';
import { provideRouter, withComponentInputBinding } from '@angular/router';
import { provideHttpClient, withInterceptors } from '@angular/common/http';
import { provideSpartanHlm } from '@spartan-ng/helm/utils';

import { routes } from './app.routes';
import { authInterceptor } from './core/interceptors/auth-interceptor';

export const appConfig: ApplicationConfig = {
  providers: [
    provideBrowserGlobalErrorListeners(),
    provideRouter(routes, withComponentInputBinding()),
    // No XSRF configuration: the API takes no cookies, only a bearer token, which a cross-site
    // page can't send.
    provideHttpClient(withInterceptors([authInterceptor])),
    // Spartan's overlays (dialogs, menus, toasts) stack correctly on Angular 21+.
    provideSpartanHlm(),
  ],
};
