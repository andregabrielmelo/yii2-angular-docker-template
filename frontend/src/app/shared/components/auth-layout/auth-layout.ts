import { ChangeDetectionStrategy, Component } from '@angular/core';
import { RouterLink, RouterOutlet } from '@angular/router';
import { NgIcon, provideIcons } from '@ng-icons/core';
import { lucideBox } from '@ng-icons/lucide';
import { APP_NAME } from '../../../core/constants/app-name';
import { ThemeToggle } from '../theme-toggle/theme-toggle';

/** The account pages (app.routes.ts): the logo and the theme toggle, then the page, centered. */
@Component({
  selector: 'app-auth-layout',
  imports: [RouterOutlet, RouterLink, NgIcon, ThemeToggle],
  providers: [provideIcons({ lucideBox })],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './auth-layout.html',
})
export class AuthLayout {
  protected readonly appName = APP_NAME;
}
