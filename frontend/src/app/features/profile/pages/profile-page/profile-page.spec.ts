import { TestBed } from '@angular/core/testing';
import { HttpErrorResponse } from '@angular/common/http';
import { signal } from '@angular/core';
import { provideRouter } from '@angular/router';
import { of, throwError } from 'rxjs';
import { vi } from 'vitest';
import { ProfilePage } from './profile-page';
import type { CurrentUser } from '../../../../core/services/current-user-service';
import { CurrentUserService } from '../../../../core/services/current-user-service';
import { AuthService } from '../../../../core/services/auth-service';
import { ProfileService } from '../../services/profile-service';

describe('ProfilePage', () => {
  const profile = {
    id: 7,
    name: 'Ada',
    email: 'ada@example.com',
    version: 2,
    role: 'user',
    permissions: [],
  } as unknown as CurrentUser;

  function setup(update: ReturnType<typeof vi.fn>, changePassword = vi.fn()) {
    const set = vi.fn();
    const clear = vi.fn();
    TestBed.configureTestingModule({
      imports: [ProfilePage],
      providers: [
        provideRouter([]),
        { provide: ProfileService, useValue: { update } },
        { provide: AuthService, useValue: { changePassword } },
        {
          provide: CurrentUserService,
          useValue: { load: () => of(profile), profile: signal(profile), set, clear },
        },
      ],
    });
    const fixture = TestBed.createComponent(ProfilePage);
    fixture.detectChanges();
    return { fixture, page: fixture.componentInstance, set, clear };
  }

  it('starts from the current name', () => {
    const { page } = setup(vi.fn());

    expect(page.model().name).toBe('Ada');
  });

  it('saves the trimmed name with the version it was loaded at', async () => {
    const saved = { ...profile, name: 'Ada Lovelace', version: 3 };
    const update = vi.fn().mockReturnValue(of(saved));
    const { fixture, page, set } = setup(update);

    page.model.set({ name: '  Ada Lovelace ' });
    await page.save();
    fixture.detectChanges();

    expect(update).toHaveBeenCalledWith({ name: 'Ada Lovelace', version: 2 });
    expect(set).toHaveBeenCalledWith(saved);
    expect((fixture.nativeElement as HTMLElement).textContent).toContain('Profile saved.');
  });

  it('does not save an empty name', async () => {
    const update = vi.fn();
    const { page } = setup(update);

    page.model.set({ name: '' });
    await page.save();

    expect(update).not.toHaveBeenCalled();
  });

  it("shows the API's messages for the name under it", async () => {
    const update = vi.fn().mockReturnValue(
      throwError(
        () =>
          new HttpErrorResponse({
            status: 422,
            error: { errors: { name: ['Name is too long.', 'Name has a forbidden character.'] } },
          }),
      ),
    );
    const { fixture, page } = setup(update);

    await page.save();
    fixture.detectChanges();

    const errors = [
      ...(fixture.nativeElement as HTMLElement).querySelectorAll('#name-errors li'),
    ].map((li) => li.textContent.trim());
    expect(errors).toEqual(['Name is too long.', 'Name has a forbidden character.']);
    expect(page.status()).toBe('idle');
    expect(page.errorMessage()).toBeNull();
  });

  it('reloads the profile when it was saved elsewhere first (409)', async () => {
    const update = vi.fn().mockReturnValue(
      throwError(
        () =>
          new HttpErrorResponse({
            status: 409,
            error: { code: 'conflict', detail: 'Someone else changed this record.' },
          }),
      ),
    );
    const { page, clear } = setup(update);

    await page.save();

    expect(clear).toHaveBeenCalled();
    expect(page.errorMessage()).toBe('Someone else changed this record.');
  });

  it('changes the password and says the other devices are signed out', async () => {
    const changePassword = vi.fn().mockReturnValue(of(undefined));
    const { fixture, page } = setup(vi.fn(), changePassword);

    page.passwordModel.set({ currentPassword: 'old secret', password: 'new secret' });
    await page.changePassword();
    fixture.detectChanges();

    expect(changePassword).toHaveBeenCalledWith('old secret', 'new secret');
    expect((fixture.nativeElement as HTMLElement).textContent).toContain(
      'Your other devices are signed out.',
    );
  });

  it('shows a wrong current password next to its field', async () => {
    const changePassword = vi.fn().mockReturnValue(
      throwError(
        () =>
          new HttpErrorResponse({
            status: 422,
            error: { errors: { current_password: ['Incorrect password.'] } },
          }),
      ),
    );
    const { fixture, page } = setup(vi.fn(), changePassword);

    page.passwordModel.set({ currentPassword: 'wrong one', password: 'new secret' });
    await page.changePassword();
    fixture.detectChanges();

    const error = (fixture.nativeElement as HTMLElement).querySelector('#currentPassword-errors');
    expect(error?.textContent).toContain('Incorrect password.');
  });
});
