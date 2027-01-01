import { DatePipe } from '@angular/common';
import { Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { AdminUsersService } from '../../../../core/api/admin-users.service';
import { AuthService } from '../../../../core/auth/auth.service';
import { I18nService } from '../../../../core/i18n/i18n.service';
import { TranslatePipe } from '../../../../core/i18n/translate.pipe';
import { AdminUser } from '../../../../core/models/admin-user.model';
import { ALL_ROLES, ROLE_LABELS } from '../../../../core/models/role';
import { apiErrorMessage } from '../../../../core/utils/api-error';

@Component({
  selector: 'app-admin-users-page',
  imports: [DatePipe, FormsModule, RouterLink, TranslatePipe],
  templateUrl: './admin-users.page.html',
  styleUrl: './admin-users.page.scss',
})
export class AdminUsersPage {
  private readonly api = inject(AdminUsersService);
  private readonly auth = inject(AuthService);
  private readonly i18n = inject(I18nService);

  readonly users = signal<AdminUser[]>([]);
  readonly loading = signal(false);
  readonly error = signal<string | null>(null);
  readonly busyId = signal<string | null>(null);

  readonly q = signal('');
  readonly role = signal('');
  readonly status = signal('');
  readonly page = signal(1);
  readonly pages = signal(1);
  readonly total = signal(0);
  readonly pageSize = 20;

  readonly roles = ALL_ROLES;
  readonly roleLabels = ROLE_LABELS;

  constructor() {
    this.load();
  }

  get currentUserId(): string | null {
    return this.auth.currentUser()?.id ?? null;
  }

  isSelf(user: AdminUser): boolean {
    return this.currentUserId !== null && user.id === this.currentUserId;
  }

  load(): void {
    this.loading.set(true);
    this.error.set(null);
    this.api
      .list({
        q: this.q(),
        role: this.role(),
        status: this.status() as 'active' | 'inactive' | '',
        page: this.page(),
        limit: this.pageSize,
      })
      .subscribe({
        next: (res) => {
          this.users.set(res.items);
          this.page.set(res.pagination.page);
          this.pages.set(Math.max(1, res.pagination.pages));
          this.total.set(res.pagination.total);
          this.loading.set(false);
        },
        error: (err) => {
          this.error.set(apiErrorMessage(err, 'Failed to load users.'));
          this.loading.set(false);
        },
      });
  }

  applyFilters(): void {
    this.page.set(1);
    this.load();
  }

  resetFilters(): void {
    this.q.set('');
    this.role.set('');
    this.status.set('');
    this.page.set(1);
    this.load();
  }

  goToPage(next: number): void {
    if (next < 1 || next > this.pages() || next === this.page()) {
      return;
    }
    this.page.set(next);
    this.load();
  }

  activate(user: AdminUser): void {
    if (this.busyId() !== null) {
      return;
    }
    this.busyId.set(user.id);
    this.error.set(null);
    this.api.activate(user.id).subscribe({
      next: () => {
        this.busyId.set(null);
        this.load();
      },
      error: (err) => {
        this.busyId.set(null);
        this.error.set(apiErrorMessage(err, 'Action failed.'));
      },
    });
  }

  deactivate(user: AdminUser): void {
    if (this.busyId() !== null || this.isSelf(user)) {
      return;
    }
    const name = user.fullName || `${user.firstName} ${user.lastName}`;
    const confirmed = window.confirm(
      this.i18n.t('Deactivate {name}? They will no longer be able to sign in.', { name }),
    );
    if (!confirmed) {
      return;
    }
    this.busyId.set(user.id);
    this.error.set(null);
    this.api.deactivate(user.id).subscribe({
      next: () => {
        this.busyId.set(null);
        this.load();
      },
      error: (err) => {
        this.busyId.set(null);
        this.error.set(apiErrorMessage(err, 'Action failed.'));
      },
    });
  }
}
