import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ProfileService } from './profile-service';

describe('ProfileService', () => {
  it('saves the profile as a PATCH of /api/users/me', () => {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    const service = TestBed.inject(ProfileService);
    const httpMock = TestBed.inject(HttpTestingController);

    service.update({ name: 'Grace Hopper', version: 3 }).subscribe();
    const request = httpMock.expectOne('api/users/me');
    request.flush({ id: 7, name: 'Grace Hopper' });

    expect(request.request.method).toBe('PATCH');
    expect(request.request.body).toEqual({ name: 'Grace Hopper', version: 3 });
    httpMock.verify();
  });
});
