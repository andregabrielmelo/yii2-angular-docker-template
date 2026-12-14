import { TestBed } from '@angular/core/testing';
import { signal } from '@angular/core';
import { provideRouter } from '@angular/router';
import { HomePage } from './home-page';
import { CurrentUserService } from '../../../../core/services/current-user-service';
import { Permission } from '../../../../core/enums/permissions';

describe('HomePage', () => {
  async function render(permissions: string[] = []) {
    TestBed.configureTestingModule({
      imports: [HomePage],
      providers: [
        provideRouter([]),
        {
          provide: CurrentUserService,
          useValue: {
            profile: signal({ id: 7, name: 'Ada Lovelace', email: 'ada@example.com' }),
            hasPermission: (p: string) => permissions.includes(p),
          },
        },
      ],
    });
    const fixture = TestBed.createComponent(HomePage);
    await fixture.whenStable();
    return fixture.nativeElement as HTMLElement;
  }

  it('welcomes the user by name', async () => {
    const element = await render();

    expect(element.querySelector('h1')?.textContent).toContain('Welcome, Ada Lovelace!');
    expect(element.textContent).toContain('Signed in as ada@example.com');
  });

  it('links to the profile', async () => {
    const element = await render();

    expect(element.querySelector('a[href="/profile"]')?.textContent).toContain('Edit profile');
  });

  it('links to the users only with users:read', async () => {
    expect((await render()).querySelector('a[href="/users"]')).toBeNull();
    TestBed.resetTestingModule();

    const admin = await render([Permission.UsersRead]);
    expect(admin.querySelector('a[href="/users"]')?.textContent).toContain('Manage users');
  });
});
