import { DatePipe, NgClass } from '@angular/common';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { LoansService } from '../../../../core/api/loans.service';
import {
  INSTALLMENT_STATUS_BADGE,
  INSTALLMENT_STATUS_LABELS,
  LOAN_STATUS_BADGE,
  LOAN_STATUS_LABELS,
  LoanDetail,
  LoanInstallment,
  REPAYMENT_METHODS,
  REPAYMENT_METHOD_LABELS,
  RepaymentMethod,
  RepaymentPayload,
} from '../../../../core/models/loan.model';
import { MoneyPipe } from '../../../../core/pipes/money.pipe';
import { TranslatePipe } from '../../../../core/i18n/translate.pipe';

const COLLATERAL_TYPE_LABELS: Record<string, string> = {
  PROPERTY: 'Property',
  VEHICLE: 'Vehicle',
  DEPOSIT: 'Deposit',
  EQUIPMENT: 'Equipment',
};

const COLLATERAL_STATUS_LABELS: Record<string, string> = {
  PLEDGED: 'Pledged',
  RELEASED: 'Released',
  SEIZED: 'Seized',
};

const COLLATERAL_STATUS_BADGE: Record<string, string> = {
  PLEDGED: 'text-bg-info',
  RELEASED: 'text-bg-secondary',
  SEIZED: 'text-bg-danger',
};

const PAYMENT_METHOD_LABELS: Record<string, string> = {
  ANNUITY: 'Annuity',
  DECLINING_BALANCE: 'Declining balance',
};

function toCents(value: string): number {
  const [whole = '0', fraction = ''] = value.split('.');
  return Number(whole) * 100 + Number((fraction + '00').slice(0, 2));
}

function fromCents(cents: number): string {
  const safe = Math.max(0, Math.round(cents));
  return `${Math.floor(safe / 100)}.${String(safe % 100).padStart(2, '0')}`;
}

@Component({
  selector: 'app-loan-detail-page',
  imports: [DatePipe, FormsModule, MoneyPipe, NgClass, RouterLink, TranslatePipe],
  templateUrl: './loan-detail.page.html',
})
export class LoanDetailPage {
  private readonly api = inject(LoansService);
  private readonly route = inject(ActivatedRoute);
  private readonly loanId: string;

  readonly loan = signal<LoanDetail | null>(null);
  readonly loading = signal(false);
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);
  readonly success = signal<string | null>(null);

  readonly repaymentAmount = signal('');
  readonly repaymentMethod = signal<RepaymentMethod>('CASH');
  readonly repaymentDate = signal(new Date().toISOString().slice(0, 10));
  readonly repaymentNote = signal('');

  readonly loanStatusLabels = LOAN_STATUS_LABELS;
  readonly loanStatusBadge = LOAN_STATUS_BADGE;
  readonly installmentStatusLabels = INSTALLMENT_STATUS_LABELS;
  readonly installmentStatusBadge = INSTALLMENT_STATUS_BADGE;
  readonly methods = REPAYMENT_METHODS;
  readonly methodLabels = REPAYMENT_METHOD_LABELS;
  readonly collateralTypeLabels = COLLATERAL_TYPE_LABELS;
  readonly collateralStatusLabels = COLLATERAL_STATUS_LABELS;
  readonly collateralStatusBadge = COLLATERAL_STATUS_BADGE;
  readonly paymentMethodLabels = PAYMENT_METHOD_LABELS;

  readonly outstandingTotal = computed(() => {
    const loan = this.loan();
    if (!loan) return '0.00';
    return fromCents(
      toCents(loan.outstandingPrincipal) + toCents(loan.outstandingInterest) + toCents(loan.outstandingFees),
    );
  });

  constructor() {
    this.loanId = this.route.snapshot.paramMap.get('id') ?? '';
    if (!this.loanId) {
      this.error.set('Loan not found.');
      return;
    }
    this.load();
  }

  load(): void {
    this.loading.set(true);
    this.error.set(null);
    this.api.get(this.loanId).subscribe({
      next: ({ loan }) => {
        this.loan.set(loan);
        this.loading.set(false);
      },
      error: (err) => {
        this.loading.set(false);
        this.error.set(this.errorMessage(err, 'Failed to load loan.'));
      },
    });
  }

  paidTotal(installment: LoanInstallment): string {
    return fromCents(
      toCents(installment.principalPaid) +
        toCents(installment.interestPaid) +
        toCents(installment.feePaid),
    );
  }

  fillFullOutstanding(): void {
    this.repaymentAmount.set(this.outstandingTotal());
  }

  recordRepayment(): void {
    const loan = this.loan();
    if (!loan) return;
    const amount = this.repaymentAmount().trim();
    if (amount === '') {
      this.error.set('Enter the repayment amount.');
      this.success.set(null);
      return;
    }
    if (!confirm(`Record a repayment of ${amount} ${loan.currency} for ${loan.reference}?`)) return;

    const payload: RepaymentPayload = {
      amount,
      method: this.repaymentMethod(),
      paymentDate: this.repaymentDate().trim() || undefined,
      note: this.repaymentNote().trim() || undefined,
    };

    this.busy.set(true);
    this.error.set(null);
    this.success.set(null);
    this.api.recordRepayment(this.loanId, payload).subscribe({
      next: (res) => {
        this.busy.set(false);
        this.loan.set(res.loan);
        this.repaymentAmount.set('');
        this.repaymentNote.set('');
        const unallocated = res.repayment.unallocatedAmount;
        const extra = unallocated !== '0.00' ? ` (${unallocated} ${loan.currency} unallocated)` : '';
        this.success.set(`Repayment ${res.repayment.reference} recorded${extra}.`);
      },
      error: (err) => {
        this.busy.set(false);
        this.success.set(null);
        this.error.set(this.errorMessage(err, 'Failed to record repayment.'));
      },
    });
  }

  private errorMessage(err: unknown, fallback: string): string {
    const body = (err as { error?: { message?: string; errors?: Record<string, string[]> } })?.error;
    const details = body?.errors ? Object.values(body.errors).flat().filter(Boolean) : [];
    if (details.length > 0) {
      return details.join(' ');
    }
    return body?.message ?? fallback;
  }
}
