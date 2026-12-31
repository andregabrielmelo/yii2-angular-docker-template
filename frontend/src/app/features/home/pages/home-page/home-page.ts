import { ChangeDetectionStrategy, Component, computed, inject } from '@angular/core';
import { RouterLink } from '@angular/router';
import { NgIcon, provideIcons } from '@ng-icons/core';
import { lucideArrowRight } from '@ng-icons/lucide';
import { HlmButton } from '@spartan-ng/helm/button';
import { HlmCardImports } from '@spartan-ng/helm/card';
import { Permission } from '../../../../core/enums/permissions';
import { CurrentUserService } from '../../../../core/services/current-user-service';

/** The signed-in start page: who is signed in, and the way to each section they can use. */
@Component({
  selector: 'app-home-page',
  imports: [RouterLink, NgIcon, HlmButton, HlmCardImports],
  providers: [provideIcons({ lucideArrowRight })],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './home-page.html',
})
export class HomePage {
  private readonly currentUser = inject(CurrentUserService);

  // From GET /api/v1/users/me, which the route's guard has already loaded.
  protected readonly profile = this.currentUser.profile;
  protected readonly canManageUsers = computed(
    () => this.profile() !== null && this.currentUser.hasPermission(Permission.UsersRead),
  );
}
