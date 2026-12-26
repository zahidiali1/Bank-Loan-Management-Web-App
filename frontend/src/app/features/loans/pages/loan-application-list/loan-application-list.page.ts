import { DatePipe, NgClass } from '@angular/common';
import { Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { LoanApplicationsService } from '../../../../core/api/loan-applications.service';
import { AuthService } from '../../../../core/auth/auth.service';
import { currencyForCountry } from '../../../../core/data/currencies';
import {
  LOAN_APPLICATION_STATUSES,
  LOAN_APPLICATION_STATUS_BADGE,
  LOAN_APPLICATION_STATUS_LABELS,
  LoanApplicationSummary,
} from '../../../../core/models/loan-application.model';
import { UserRole } from '../../../../core/models/role';

@Component({
  selector: 'app-loan-application-list-page',
  imports: [DatePipe, FormsModule, NgClass, RouterLink],
  templateUrl: './loan-application-list.page.html',
})
export class LoanApplicationListPage {
  private readonly api = inject(LoanApplicationsService);
  private readonly auth = inject(AuthService);

  readonly items = signal<LoanApplicationSummary[]>([]);
  readonly total = signal(0);
  readonly q = signal('');
  readonly status = signal('');
  readonly loading = signal(false);
  readonly error = signal<string | null>(null);

  readonly statuses = LOAN_APPLICATION_STATUSES;
  readonly statusLabels = LOAN_APPLICATION_STATUS_LABELS;
  readonly statusBadge = LOAN_APPLICATION_STATUS_BADGE;
  readonly currencyFor = (country: string | null | undefined) => currencyForCountry(country);
  readonly canCreate = () =>
    this.auth.hasAnyRole([UserRole.LoanOfficer, UserRole.LendingManager, UserRole.Admin]);

  constructor() {
    this.load();
  }

  load(): void {
    this.loading.set(true);
    this.error.set(null);
    this.api.list({ q: this.q(), status: this.status(), limit: 50 }).subscribe({
      next: (res) => {
        this.items.set(res.items);
        this.total.set(res.pagination.total);
        this.loading.set(false);
      },
      error: (err) => {
        this.error.set(err?.error?.message ?? 'Failed to load loan applications.');
        this.loading.set(false);
      },
    });
  }

  onStatusChange(value: string): void {
    this.status.set(value);
    this.load();
  }

  clearFilters(): void {
    this.q.set('');
    this.status.set('');
    this.load();
  }
}
