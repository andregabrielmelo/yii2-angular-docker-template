import type { OnInit } from '@angular/core';
import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormField, form, maxLength, minLength, required, submit } from '@angular/forms/signals';
import { firstValueFrom } from 'rxjs';
import { FieldErrors } from '../../../../shared/components/field-errors/field-errors';
import { fieldErrorsFrom } from '../../../../shared/validators/server-errors';
import { HttpErrorResponse } from '@angular/common/http';
import { CurrentUserService } from '../../../../core/services/current-user-service';
import { AuthService } from '../../../../core/services/auth-service';
import { ProfileService } from '../../services/profile-service';
import { HlmButton } from '@spartan-ng/helm/button';
import { HlmCardImports } from '@spartan-ng/helm/card';
import { HlmInput } from '@spartan-ng/helm/input';
import { HlmLabel } from '@spartan-ng/helm/label';
import { problemMessage } from '../../../../core/types/problem';

type Status = 'idle' | 'saved';

/**
 * The signed-in user's own profile (their name) and password. Changing the password signs every
 * other device out; this tab gets new tokens and stays signed in.
 */
@Component({
  selector: 'app-profile-page',
  imports: [FormField, FieldErrors, HlmButton, HlmCardImports, HlmInput, HlmLabel],
  changeDetection: ChangeDetectionStrategy.OnPush,
  templateUrl: './profile-page.html',
})
export class ProfilePage implements OnInit {
  private readonly currentUser = inject(CurrentUserService);
  private readonly profileService = inject(ProfileService);
  private readonly authService = inject(AuthService);

  readonly profile = this.currentUser.profile;
  readonly status = signal<Status>('idle');
  readonly errorMessage = signal<string | null>(null);

  readonly model = signal({ name: '' });
  readonly form = form(this.model, (path) => {
    required(path.name, { message: 'Enter your name.' });
    maxLength(path.name, 100, { message: 'Use at most 100 characters.' });
  });

  readonly passwordStatus = signal<Status>('idle');
  readonly passwordMessage = signal<string | null>(null);

  readonly passwordModel = signal({ currentPassword: '', password: '' });
  readonly passwordForm = form(this.passwordModel, (path) => {
    required(path.currentPassword, { message: 'Enter your current password.' });
    maxLength(path.currentPassword, 72, { message: 'Use at most 72 characters.' });
    required(path.password, { message: 'Choose a new password.' });
    minLength(path.password, 8, { message: 'Use at least 8 characters.' });
    maxLength(path.password, 72, { message: 'Use at most 72 characters.' });
  });

  ngOnInit(): void {
    this.fillForm();
  }

  private fillForm(): void {
    this.currentUser.load().subscribe((profile) => {
      if (profile) {
        this.model.set({ name: profile.name });
      }
    });
  }

  save(event?: Event): Promise<boolean> {
    event?.preventDefault();
    const profile = this.profile();
    if (!profile) {
      return Promise.resolve(false);
    }
    return submit(this.form, async () => {
      const name = this.model().name.trim();
      this.status.set('idle');
      this.errorMessage.set(null);
      try {
        const saved = await firstValueFrom(this.profileService.update({ name }));
        this.currentUser.set(saved);
        this.status.set('saved');
        return undefined;
      } catch (error) {
        if (!(error instanceof HttpErrorResponse)) {
          throw error;
        }
        const fieldErrors = fieldErrorsFrom(error, { name: this.form.name });
        if (fieldErrors.length === 0) {
          this.errorMessage.set(
            problemMessage(error, 'Your profile could not be saved. Please try again later.'),
          );
        }
        return fieldErrors;
      }
    });
  }

  changePassword(event?: Event): Promise<boolean> {
    event?.preventDefault();
    return submit(this.passwordForm, async () => {
      const { currentPassword, password } = this.passwordModel();
      this.passwordStatus.set('idle');
      this.passwordMessage.set(null);
      try {
        await firstValueFrom(this.authService.changePassword(currentPassword, password), {
          defaultValue: undefined,
        });
        this.passwordForm().reset({ currentPassword: '', password: '' });
        this.passwordStatus.set('saved');
        return undefined;
      } catch (error) {
        if (!(error instanceof HttpErrorResponse)) {
          throw error;
        }
        const fieldErrors = fieldErrorsFrom(error, {
          current_password: this.passwordForm.currentPassword,
          password: this.passwordForm.password,
        });
        if (fieldErrors.length === 0) {
          this.passwordMessage.set(
            problemMessage(error, 'Your password could not be changed. Please try again later.'),
          );
        }
        return fieldErrors;
      }
    });
  }
}
