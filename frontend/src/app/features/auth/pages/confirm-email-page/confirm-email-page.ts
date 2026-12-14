import type { OnInit } from '@angular/core';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { AccountService } from '../../services/account-service';
import { HlmCardImports } from '@spartan-ng/helm/card';
import { takeFragmentParams } from '../../../../core/router/fragment-params';

type Status = 'confirming' | 'confirmed' | 'failed';

/**
 * Opened from the confirmation email, `/auth/confirm-email#token=…`: confirms the address with the
 * token in the link's fragment, which never reaches a server's logs.
 */
@Component({
  selector: 'app-confirm-email-page',
  imports: [RouterLink, HlmCardImports],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './confirm-email-page.html',
})
export class ConfirmEmailPage implements OnInit {
  private readonly account = inject(AccountService);

  readonly status = signal<Status>('confirming');

  ngOnInit(): void {
    const token = takeFragmentParams().get('token');
    if (!token) {
      this.status.set('failed');
      return;
    }

    this.account.confirmEmail(token).subscribe({
      next: () => this.status.set('confirmed'),
      error: () => this.status.set('failed'),
    });
  }
}
