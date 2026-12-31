import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { Observable } from 'rxjs';
import { environment } from '../../../environments/environment';
import {
  AccountTwoFactorConfirmResponse,
  AccountTwoFactorRequestResponse,
  AuthUser,
} from '../auth/auth.models';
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

  requestEnableTwoFactor(password: string): Observable<AccountTwoFactorRequestResponse> {
    return this.http.post<AccountTwoFactorRequestResponse>(`${this.base}/2fa/enable/request`, { password });
  }

  confirmEnableTwoFactor(code: string): Observable<AccountTwoFactorConfirmResponse> {
    return this.http.post<AccountTwoFactorConfirmResponse>(`${this.base}/2fa/enable/confirm`, { code });
  }

  requestDisableTwoFactor(password: string): Observable<AccountTwoFactorRequestResponse> {
    return this.http.post<AccountTwoFactorRequestResponse>(`${this.base}/2fa/disable/request`, { password });
  }

  confirmDisableTwoFactor(code: string): Observable<AccountTwoFactorConfirmResponse> {
    return this.http.post<AccountTwoFactorConfirmResponse>(`${this.base}/2fa/disable/confirm`, { code });
  }
}
