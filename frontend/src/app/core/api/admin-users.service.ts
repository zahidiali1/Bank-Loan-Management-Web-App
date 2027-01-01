import { HttpClient, HttpParams } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import {
  AdminUserListFilters,
  AdminUserListResponse,
  AdminUserPayload,
  AdminUserResponse,
} from '../models/admin-user.model';

@Injectable({ providedIn: 'root' })
export class AdminUsersService {
  private readonly http = inject(HttpClient);
  private readonly base = `${environment.apiBaseUrl}/admin/users`;

  list(filters: AdminUserListFilters = {}): Observable<AdminUserListResponse> {
    let params = new HttpParams();
    for (const [key, value] of Object.entries(filters)) {
      if (value !== undefined && value !== null && value !== '') {
        params = params.set(key, String(value));
      }
    }
    return this.http.get<AdminUserListResponse>(this.base, { params });
  }

  get(id: string): Observable<AdminUserResponse> {
    return this.http.get<AdminUserResponse>(`${this.base}/${id}`);
  }

  create(payload: AdminUserPayload): Observable<AdminUserResponse> {
    return this.http.post<AdminUserResponse>(this.base, payload);
  }

  update(id: string, payload: AdminUserPayload): Observable<AdminUserResponse> {
    return this.http.put<AdminUserResponse>(`${this.base}/${id}`, payload);
  }

  activate(id: string): Observable<AdminUserResponse> {
    return this.http.post<AdminUserResponse>(`${this.base}/${id}/activate`, {});
  }

  deactivate(id: string): Observable<AdminUserResponse> {
    return this.http.post<AdminUserResponse>(`${this.base}/${id}/deactivate`, {});
  }
}
