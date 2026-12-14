import { Injectable, computed, signal } from '@angular/core';
import { UserRole } from '../models/role';

/**
 * Phase 1 stub. Phase 2 replaces this with real JWT + 2FA login,
 * token storage, and profile loading from /api/me.
 */
@Injectable({ providedIn: 'root' })
export class AuthService {
  readonly currentRole = signal<UserRole>(UserRole.Admin);
  readonly isAuthenticated = signal(false);

  readonly role = computed(() => this.currentRole());

  hasAnyRole(roles: readonly UserRole[]): boolean {
    return roles.includes(this.currentRole());
  }
}
