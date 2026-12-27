import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import { AuthUser } from '../auth/auth.models';
import { AccountResponse, AccountUpdatePayload } from '../models/settings.model';

@Injectable({ providedIn: 'root' })
export class AccountService {
  private readonly http = inject(HttpClient);
  private readonly base = `${environment.apiBaseUrl}/account`;

  updateSettings(payload: AccountUpdatePayload): Observable<AccountResponse> {
    return this.http.patch<AccountResponse>(`${this.base}/settings`, payload);
  }

  uploadAvatar(file: File): Observable<AccountResponse> {
    const form = new FormData();
    form.append('avatar', file);
    return this.http.post<AccountResponse>(`${this.base}/avatar`, form);
  }

  removeAvatar(): Observable<AccountResponse> {
    return this.http.delete<AccountResponse>(`${this.base}/avatar`);
  }

  getSettings(): Observable<{ user: AuthUser }> {
    return this.http.get<{ user: AuthUser }>(`${this.base}/settings`);
  }
}
