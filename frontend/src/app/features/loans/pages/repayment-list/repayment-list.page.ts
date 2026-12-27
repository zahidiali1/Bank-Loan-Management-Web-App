import { DatePipe, NgClass } from '@angular/common';
import { Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { RepaymentsService } from '../../../../core/api/repayments.service';
import {
  REPAYMENT_METHODS,
  REPAYMENT_METHOD_LABELS,
  RepaymentDetail,
  RepaymentSummary,
} from '../../../../core/models/loan.model';
import { MoneyPipe } from '../../../../core/pipes/money.pipe';
import { TranslatePipe } from '../../../../core/i18n/translate.pipe';

@Component({
  selector: 'app-repayment-list-page',
  imports: [DatePipe, FormsModule, MoneyPipe, NgClass, RouterLink, TranslatePipe],
  templateUrl: './repayment-list.page.html',
})
export class RepaymentListPage {
  private readonly api = inject(RepaymentsService);

  readonly items = signal<RepaymentSummary[]>([]);
  readonly total = signal(0);
  readonly q = signal('');
  readonly method = signal('');
  readonly loading = signal(false);
  readonly error = signal<string | null>(null);

  readonly selected = signal<RepaymentDetail | null>(null);
  readonly detailLoading = signal(false);
  readonly detailError = signal<string | null>(null);

  readonly methods = REPAYMENT_METHODS;
  readonly methodLabels = REPAYMENT_METHOD_LABELS;

  constructor() {
    this.load();
  }

  load(): void {
    this.loading.set(true);
    this.error.set(null);
    this.selected.set(null);
    this.detailError.set(null);
    this.api.list({ q: this.q(), method: this.method(), limit: 50 }).subscribe({
      next: (res) => {
        this.items.set(res.items);
        this.total.set(res.pagination.total);
        this.loading.set(false);
      },
      error: (err) => {
        this.error.set(err?.error?.message ?? 'Failed to load repayments.');
        this.loading.set(false);
      },
    });
  }

  onMethodChange(value: string): void {
    this.method.set(value);
    this.load();
  }

  clearFilters(): void {
    this.q.set('');
    this.method.set('');
    this.load();
  }

  toggleDetail(item: RepaymentSummary): void {
    if (this.selected()?.id === item.id) {
      this.selected.set(null);
      return;
    }
    this.detailLoading.set(true);
    this.detailError.set(null);
    this.api.get(item.id).subscribe({
      next: ({ repayment }) => {
        this.selected.set(repayment);
        this.detailLoading.set(false);
      },
      error: (err) => {
        this.selected.set(null);
        this.detailLoading.set(false);
        this.detailError.set(err?.error?.message ?? 'Failed to load repayment details.');
      },
    });
  }
}
