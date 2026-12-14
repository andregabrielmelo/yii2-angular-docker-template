import { TestBed } from '@angular/core/testing';
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { UsersService } from './users-service';
import type { UserPage } from '../types/users-model';

describe('UsersService', () => {
  function setup() {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    return {
      service: TestBed.inject(UsersService),
      httpMock: TestBed.inject(HttpTestingController),
    };
  }

  it('requests a page of users with the API query parameter names', () => {
    const { service, httpMock } = setup();
    let received: UserPage | undefined;

    service.list({ page: 2, perPage: 20 }).subscribe((page) => (received = page));
    const request = httpMock.expectOne('api/users?page=2&limit=20');
    request.flush({
      items: [],
      total: 0,
      _meta: { totalCount: 0, pageCount: 0, currentPage: 2, perPage: 20 },
    });

    expect(request.request.method).toBe('GET');
    expect(received?._meta.currentPage).toBe(2);
    httpMock.verify();
  });

  it('sends the sort and the search when there are some', () => {
    const { service, httpMock } = setup();

    service.list({ page: 1, perPage: 10, sort: '-name', q: 'ada' }).subscribe();

    httpMock.expectOne('api/users?page=1&limit=10&sort=-name&q=ada').flush({
      items: [],
      total: 0,
      _meta: { totalCount: 0, pageCount: 0, currentPage: 1, perPage: 10 },
    });
    httpMock.verify();
  });

  it('deletes a user by id', () => {
    const { service, httpMock } = setup();

    service.delete(7).subscribe();
    const request = httpMock.expectOne('api/users/7');
    request.flush(null, { status: 204, statusText: 'No Content' });

    expect(request.request.method).toBe('DELETE');
    httpMock.verify();
  });
});
