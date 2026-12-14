import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormField, form, maxLength, minLength, required, submit } from '@angular/forms/signals';
import { firstValueFrom } from 'rxjs';
import { FieldErrors } from '../../../../shared/components/field-errors/field-errors';
import { fieldErrorsFrom } from '../../../../shared/validators/server-errors';
import { HttpErrorResponse } from '@angular/common/http';
import { RouterLink } from '@angular/router';
import { AccountService } from '../../services/account-service';
import { HlmButton } from '@spartan-ng/helm/button';
import { HlmCardImports } from '@spartan-ng/helm/card';
import { HlmInput } from '@spartan-ng/helm/input';
import { HlmLabel } from '@spartan-ng/helm/label';
import { problemMessage, readProblem } from '../../../../core/types/problem';
import { takeFragmentParams } from '../../../../core/router/fragment-params';

type Status = 'idle' | 'done' | 'invalid-link';

/**
 * Opened from the reset email, `/auth/reset-password#token=…`: sets a new password with the token
 * in the link's fragment, which never reaches a server's logs. It's read once, when the page
 * opens, and taken out of the address. Every session of the account ends, so the user signs in
 * again with the new password.
 */
@Component({
  selector: 'app-reset-password-page',
  imports: [FormField, FieldErrors, RouterLink, HlmButton, HlmCardImports, HlmInput, HlmLabel],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './reset-password-page.html',
})
export class ResetPasswordPage {
  private readonly account = inject(AccountService);

  private readonly token = takeFragmentParams().get('token');

  readonly status = signal<Status>('idle');
  readonly errorMessage = signal<string | null>(null);

  readonly model = signal({ password: '' });
  readonly form = form(this.model, (path) => {
    required(path.password, { message: 'Choose a new password.' });
    minLength(path.password, 8, { message: 'Use at least 8 characters.' });
    maxLength(path.password, 72, { message: 'Use at most 72 characters.' });
  });

  onSubmit(event?: Event): Promise<boolean> {
    event?.preventDefault();
    const { token } = this;
    if (!token) {
      this.status.set('invalid-link');
      return Promise.resolve(false);
    }
    return submit(this.form, async () => {
      this.errorMessage.set(null);
      try {
        await firstValueFrom(this.account.resetPassword(token, this.model().password), {
          defaultValue: undefined,
        });
        this.status.set('done');
        return undefined;
      } catch (error) {
        if (!(error instanceof HttpErrorResponse)) {
          throw error;
        }
        // A wrong, used or expired link is about the link, not the new password: the API says
        // so with its code, or with a field error on the token.
        const { code, errors } = readProblem(error);
        if (code === 'invalid_link' || 'token' in errors) {
          this.status.set('invalid-link');
          return undefined;
        }
        const fieldErrors = fieldErrorsFrom(error, { password: this.form.password });
        if (fieldErrors.length === 0) {
          this.errorMessage.set(
            problemMessage(error, 'Your password could not be changed. Please try again later.'),
          );
        }
        return fieldErrors;
      }
    });
  }
}
