import { Injectable, inject } from '@angular/core';
import { HttpClient } from '@angular/common/http';
import type { Observable } from 'rxjs';
import { API_BASE } from '../../../core/constants/api-paths';
import type { UpdateProfileRequest, UpdateProfileResponse } from '../types/profile-model';

/** The signed-in user's own profile: PATCH /api/users/me. */
@Injectable({ providedIn: 'root' })
export class ProfileService {
  private readonly http = inject(HttpClient);

  /** Saves the changes; with `version`, a 409 says someone saved first. */
  update(request: UpdateProfileRequest): Observable<UpdateProfileResponse> {
    return this.http.patch<UpdateProfileResponse>(`${API_BASE}/users/me`, request);
  }
}
