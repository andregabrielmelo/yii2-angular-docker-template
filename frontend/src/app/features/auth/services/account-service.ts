import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import type { Observable } from 'rxjs';
import { AUTH_PATH } from '../../../core/constants/api-paths';

/** A token from an email link (confirm-email). */
interface TokenRequest {
  token: string;
}

/** An email address (resend-confirmation, forgot-password). */
interface EmailRequest {
  email: string;
}

interface ResetPasswordRequest {
  /** The token from the email link. */
  token: string;
  password: string;
}

/**
 * The account flows that don't sign anyone in: confirming an email and resetting a password,
 * with the token from the link the API emails. Signing in, out and changing the password are
 * AuthService's, because they change the session.
 */
@Injectable({ providedIn: 'root' })
export class AccountService {
  private readonly http = inject(HttpClient);

  confirmEmail(token: string): Observable<void> {
    const body: TokenRequest = { token };
    return this.http.post<void>(`${AUTH_PATH}/confirm-email`, body);
  }

  /** Always succeeds (202): the API doesn't say whether the email has an account. */
  resendConfirmation(email: string): Observable<void> {
    const body: EmailRequest = { email };
    return this.http.post<void>(`${AUTH_PATH}/resend-confirmation`, body);
  }

  /** Always succeeds (202): the API doesn't say whether the email has an account. */
  forgotPassword(email: string): Observable<void> {
    const body: EmailRequest = { email };
    return this.http.post<void>(`${AUTH_PATH}/forgot-password`, body);
  }

  /** Sets a new password and ends every session of the account. */
  resetPassword(token: string, password: string): Observable<void> {
    const body: ResetPasswordRequest = { token, password };
    return this.http.post<void>(`${AUTH_PATH}/reset-password`, body);
  }
}
