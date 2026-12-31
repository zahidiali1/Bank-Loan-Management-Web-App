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
  LoginTwoFactorResponse,
  MessageResponse,
  ResetPasswordRequest,
  TwoFactorResendRequest,
  TwoFactorSessionMeta,
  TwoFactorVerifyRequest,
} from './auth.models';

const TOKEN_KEY = 'blm_auth_token';
const PENDING_2FA_KEY = 'blm_pending_2fa_token';
const PENDING_2FA_META_KEY = 'blm_pending_2fa_meta';

@Injectable({ providedIn: 'root' })
export class AuthService {
  private readonly http = inject(HttpClient);

  readonly currentUser = signal<AuthUser | null>(null);
  readonly token = signal<string | null>(localStorage.getItem(TOKEN_KEY));
  readonly pendingTwoFactorToken = signal<string | null>(sessionStorage.getItem(PENDING_2FA_KEY));
  readonly pendingTwoFactorMeta = signal<TwoFactorSessionMeta | null>(this.readPendingMeta());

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
          this.clearSession();
          this.setPendingTwoFactor(response);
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

  resendTwoFactor(): Observable<LoginTwoFactorResponse> {
    const token = this.pendingTwoFactorToken();
    if (!token) {
      return throwError(() => new Error('Two-factor session is missing. Please sign in again.'));
    }

    const payload: TwoFactorResendRequest = { token };
    return this.http.post<LoginTwoFactorResponse>(`${environment.apiBaseUrl}/auth/2fa/resend`, payload).pipe(
      tap((response) => this.setPendingTwoFactor(response)),
    );
  }

  /** Applies a server-provided cooldown after a throttled resend attempt. */
  deferTwoFactorResend(seconds: number): void {
    const meta = this.pendingTwoFactorMeta();
    if (!meta) {
      return;
    }
    this.setPendingMeta({
      ...meta,
      resendAvailableAt: Date.now() + Math.max(0, seconds) * 1000,
    });
  }

  cancelTwoFactor(): void {
    this.clearPendingTwoFactorToken();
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

  private setPendingTwoFactor(response: LoginTwoFactorResponse): void {
    const now = Date.now();
    sessionStorage.setItem(PENDING_2FA_KEY, response.twoFactorToken);
    this.pendingTwoFactorToken.set(response.twoFactorToken);
    this.setPendingMeta({
      maskedEmail: response.maskedEmail,
      expiresAt: now + response.expiresInSeconds * 1000,
      resendAvailableAt: now + response.resendAfterSeconds * 1000,
    });
  }

  private setPendingMeta(meta: TwoFactorSessionMeta): void {
    try {
      sessionStorage.setItem(PENDING_2FA_META_KEY, JSON.stringify(meta));
    } catch {
      // Ignore storage failures (private mode); in-memory state still works.
    }
    this.pendingTwoFactorMeta.set(meta);
  }

  private readPendingMeta(): TwoFactorSessionMeta | null {
    if (!sessionStorage.getItem(PENDING_2FA_KEY)) {
      sessionStorage.removeItem(PENDING_2FA_META_KEY);
      return null;
    }
    try {
      const raw = sessionStorage.getItem(PENDING_2FA_META_KEY);
      if (!raw) {
        return null;
      }
      const parsed = JSON.parse(raw) as Partial<TwoFactorSessionMeta> | null;
      if (
        !parsed
        || typeof parsed.maskedEmail !== 'string'
        || typeof parsed.expiresAt !== 'number'
        || typeof parsed.resendAvailableAt !== 'number'
      ) {
        return null;
      }
      return {
        maskedEmail: parsed.maskedEmail,
        expiresAt: parsed.expiresAt,
        resendAvailableAt: parsed.resendAvailableAt,
      };
    } catch {
      return null;
    }
  }

  private clearPendingTwoFactorToken(): void {
    sessionStorage.removeItem(PENDING_2FA_KEY);
    sessionStorage.removeItem(PENDING_2FA_META_KEY);
    this.pendingTwoFactorToken.set(null);
    this.pendingTwoFactorMeta.set(null);
  }
}
