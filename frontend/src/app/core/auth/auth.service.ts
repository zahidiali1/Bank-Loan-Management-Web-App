import { HttpClient } from '@angular/common/http';
import { Injectable, computed, inject, signal } from '@angular/core';
import { Observable, catchError, map, of, tap, throwError } from 'rxjs';
import { environment } from '../../../environments/environment';
import { UserRole } from '../models/role';
import {
  AuthUser,
  ForgotPasswordRequest,
  LoginRequest,
  LoginResponse,
  LoginSuccessResponse,
  MessageResponse,
  ResetPasswordRequest,
  TwoFactorSetupResponse,
  TwoFactorVerifyRequest,
} from './auth.models';

const TOKEN_KEY = 'blm_auth_token';
const PENDING_2FA_KEY = 'blm_pending_2fa_token';

@Injectable({ providedIn: 'root' })
export class AuthService {
  private readonly http = inject(HttpClient);

  readonly currentUser = signal<AuthUser | null>(null);
  readonly token = signal<string | null>(localStorage.getItem(TOKEN_KEY));
  readonly pendingTwoFactorToken = signal<string | null>(sessionStorage.getItem(PENDING_2FA_KEY));

  readonly isAuthenticated = computed(() => this.token() !== null && this.currentUser() !== null);
  readonly currentRole = computed<UserRole | null>(() => this.currentUser()?.role ?? null);
  readonly role = computed(() => this.currentRole());

  hasAnyRole(roles: readonly UserRole[]): boolean {
    const role = this.currentRole();
    return role !== null && roles.includes(role);
  }

  login(payload: LoginRequest): Observable<LoginResponse> {
    return this.http.post<LoginResponse>(`${environment.apiBaseUrl}/auth/login`, payload).pipe(
      tap((response) => {
        if (response.twoFactorRequired) {
          this.setPendingTwoFactorToken(response.twoFactorToken);
          this.clearSession();
          return;
        }
        this.clearPendingTwoFactorToken();
        this.setSession(response.token, response.user);
      }),
    );
  }

  verifyTwoFactor(code: string): Observable<LoginSuccessResponse> {
    const token = this.pendingTwoFactorToken();
    if (!token) {
      return throwError(() => new Error('Two-factor session is missing. Please sign in again.'));
    }

    const payload: TwoFactorVerifyRequest = { token, code };
    return this.http.post<LoginSuccessResponse>(`${environment.apiBaseUrl}/auth/2fa/verify`, payload).pipe(
      tap((response) => {
        this.clearPendingTwoFactorToken();
        this.setSession(response.token, response.user);
      }),
    );
  }

  forgotPassword(payload: ForgotPasswordRequest): Observable<MessageResponse> {
    return this.http.post<MessageResponse>(`${environment.apiBaseUrl}/auth/password/forgot`, payload);
  }

  resetPassword(payload: ResetPasswordRequest): Observable<MessageResponse> {
    return this.http.post<MessageResponse>(`${environment.apiBaseUrl}/auth/password/reset`, payload);
  }

  setupTwoFactor(): Observable<TwoFactorSetupResponse> {
    return this.http.post<TwoFactorSetupResponse>(`${environment.apiBaseUrl}/auth/2fa/setup`, {});
  }

  enableTwoFactor(code: string): Observable<MessageResponse> {
    return this.http.post<MessageResponse>(`${environment.apiBaseUrl}/auth/2fa/enable`, { code }).pipe(
      tap(() => {
        const user = this.currentUser();
        if (user) {
          this.currentUser.set({ ...user, twoFactorEnabled: true });
        }
      }),
    );
  }

  loadCurrentUser(): Observable<AuthUser | null> {
    const token = this.token();
    if (!token) {
      this.clearSession();
      return of(null);
    }

    return this.http.get<{ user: AuthUser }>(`${environment.apiBaseUrl}/auth/me`).pipe(
      map((response) => response.user),
      tap((user) => this.currentUser.set(user)),
      catchError(() => {
        this.clearSession();
        return of(null);
      }),
    );
  }

  logout(): Observable<void> {
    const token = this.token();
    const request$ = token
      ? this.http.post(`${environment.apiBaseUrl}/auth/logout`, {}).pipe(
          map(() => void 0),
          catchError(() => of(void 0)),
        )
      : of(void 0);

    return request$.pipe(tap(() => this.clearAll()));
  }

  clearAll(): void {
    this.clearPendingTwoFactorToken();
    this.clearSession();
  }

  getToken(): string | null {
    return this.token();
  }

  private setSession(token: string, user: AuthUser): void {
    localStorage.setItem(TOKEN_KEY, token);
    this.token.set(token);
    this.currentUser.set(user);
  }

  private clearSession(): void {
    localStorage.removeItem(TOKEN_KEY);
    this.token.set(null);
    this.currentUser.set(null);
  }

  private setPendingTwoFactorToken(token: string): void {
    sessionStorage.setItem(PENDING_2FA_KEY, token);
    this.pendingTwoFactorToken.set(token);
  }

  private clearPendingTwoFactorToken(): void {
    sessionStorage.removeItem(PENDING_2FA_KEY);
    this.pendingTwoFactorToken.set(null);
  }
}
