import { DatePipe, NgClass } from '@angular/common';
import { Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { LoansService } from '../../../../core/api/loans.service';
import {
  LOAN_STATUSES,
  LOAN_STATUS_BADGE,
  LOAN_STATUS_LABELS,
  LoanSummary,
} from '../../../../core/models/loan.model';
import { MoneyPipe } from '../../../../core/pipes/money.pipe';
import { TranslatePipe } from '../../../../core/i18n/translate.pipe';

@Component({
  selector: 'app-loan-list-page',
  imports: [DatePipe, FormsModule, MoneyPipe, NgClass, RouterLink, TranslatePipe],
  templateUrl: './loan-list.page.html',
})
export class LoanListPage {
  private readonly api = inject(LoansService);

  readonly items = signal<LoanSummary[]>([]);
  readonly total = signal(0);
  readonly q = signal('');
  readonly status = signal('');
  readonly loading = signal(false);
  readonly error = signal<string | null>(null);

  readonly statuses = LOAN_STATUSES;
  readonly statusLabels = LOAN_STATUS_LABELS;
  readonly statusBadge = LOAN_STATUS_BADGE;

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
        this.error.set(err?.error?.message ?? 'Failed to load loans.');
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
