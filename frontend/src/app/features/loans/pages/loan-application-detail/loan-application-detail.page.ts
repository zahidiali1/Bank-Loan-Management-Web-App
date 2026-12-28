import { DatePipe, NgClass } from '@angular/common';
import { EMPLOYMENT_STATUS_LABELS } from '../../../../core/models/customer.model';
import { LOAN_OFFER_TYPE_LABELS } from '../../../../core/models/loan-offer.model';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { Observable } from 'rxjs';
import { LoanApplicationsService } from '../../../../core/api/loan-applications.service';
import { LOAN_STATUS_BADGE, LOAN_STATUS_LABELS } from '../../../../core/models/loan.model';
import {
  CURRENCIES,
  CurrencyOption,
  DEFAULT_CURRENCY,
  currencyForCountry,
  currencyName,
  isKnownCurrency,
  lookupCurrencyForCountry,
} from '../../../../core/data/currencies';
import {
  AnalystRecommendation,
  COLLATERAL_STATUSES,
  COLLATERAL_STATUS_BADGE,
  COLLATERAL_TYPES,
  COMMENT_TYPE_BADGE,
  COMMENT_TYPE_LABELS,
  CollateralPayload,
  CollateralStatus,
  CollateralType,
  LOAN_APPLICATION_STATUS_BADGE,
  LOAN_APPLICATION_STATUS_LABELS,
  LoanApplicationCollateral,
  LoanApplicationDetail,
  RecommendationPayload,
} from '../../../../core/models/loan-application.model';

type CollateralCurrencyMode = 'NATIONALITY' | 'MANUAL';
import { MoneyPipe } from '../../../../core/pipes/money.pipe';
import { TranslatePipe } from '../../../../core/i18n/translate.pipe';

const COLLATERAL_TYPE_LABELS: Record<CollateralType, string> = {
  PROPERTY: 'Property',
  VEHICLE: 'Vehicle',
  DEPOSIT: 'Deposit',
  EQUIPMENT: 'Equipment',
};

const COLLATERAL_STATUS_LABELS: Record<CollateralStatus, string> = {
  PLEDGED: 'Pledged',
  RELEASED: 'Released',
  SEIZED: 'Seized',
};

interface CollateralFormState {
  type: CollateralType;
  description: string;
  estimatedValue: string;
  currency: string;
  currencyMode: CollateralCurrencyMode;
  pledgedAt: string;
  status: CollateralStatus;
}

@Component({
  selector: 'app-loan-application-detail-page',
  imports: [DatePipe, FormsModule, MoneyPipe, NgClass, RouterLink, TranslatePipe],
  templateUrl: './loan-application-detail.page.html',
  styleUrl: './loan-application-detail.page.scss',
})
export class LoanApplicationDetailPage {
  private readonly api = inject(LoanApplicationsService);
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  private readonly applicationId: string;

  readonly application = signal<LoanApplicationDetail | null>(null);
  readonly customerCurrency = computed(() =>
    currencyForCountry(
      this.application()?.customer?.country ?? this.application()?.customerDetails?.country,
    ),
  );
  readonly nationalityCurrencyHint = computed(() => {
    const country = (
      this.application()?.customer?.country ?? this.application()?.customerDetails?.country ?? ''
    ).trim();
    const code = this.customerCurrency();
    if (country === '') {
      return `No country on file for this customer — using ${code} (${currencyName(code)}).`;
    }
    return lookupCurrencyForCountry(country)
      ? `Based on customer country "${country}" → ${code} (${currencyName(code)}).`
      : `No currency mapped for "${country}" — using ${code}.`;
  });
  readonly loading = signal(false);
  readonly busy = signal(false);
  readonly error = signal<string | null>(null);
  readonly success = signal<string | null>(null);

  readonly commentBody = signal('');
  readonly decisionComment = signal('');
  readonly rejectionReason = signal('');
  readonly showApproveForm = signal(false);
  readonly showRejectForm = signal(false);

  readonly recommendation = signal<AnalystRecommendation>('APPROVE');
  readonly score = signal<number | null>(null);
  readonly note = signal('');

  readonly collateralForm = signal<CollateralFormState>(this.emptyCollateralForm());
  readonly editingCollateralId = signal<string | null>(null);

  readonly statusLabels = LOAN_APPLICATION_STATUS_LABELS;
  readonly employmentLabels: Record<string, string> = EMPLOYMENT_STATUS_LABELS;
  readonly typeLabels: Record<string, string> = LOAN_OFFER_TYPE_LABELS;
  readonly statusBadge = LOAN_APPLICATION_STATUS_BADGE;
  readonly loanStatusLabels = LOAN_STATUS_LABELS;
  readonly loanStatusBadge = LOAN_STATUS_BADGE;
  readonly commentLabels = COMMENT_TYPE_LABELS;
  readonly commentBadge = COMMENT_TYPE_BADGE;
  readonly collateralTypes = COLLATERAL_TYPES;
  readonly collateralStatuses = COLLATERAL_STATUSES;
  readonly collateralBadge = COLLATERAL_STATUS_BADGE;
  readonly collateralTypeLabels = COLLATERAL_TYPE_LABELS;
  readonly collateralStatusLabels = COLLATERAL_STATUS_LABELS;
  readonly currencyOptions: readonly CurrencyOption[] = CURRENCIES;
  readonly isKnownCurrency = isKnownCurrency;
  readonly defaultCurrency = DEFAULT_CURRENCY;

  constructor() {
    this.applicationId = this.route.snapshot.paramMap.get('id') ?? '';
    if (!this.applicationId) {
      this.error.set('Loan application not found.');
      return;
    }
    this.load();
  }

  load(): void {
    this.loading.set(true);
    this.error.set(null);
    this.api.get(this.applicationId).subscribe({
      next: ({ loanApplication }) => {
        this.application.set(loanApplication);
        this.syncNationalityCurrency(loanApplication);
        this.loading.set(false);
      },
      error: (err) => {
        this.loading.set(false);
        this.error.set(this.errorMessage(err, 'Failed to load loan application.'));
      },
    });
  }

  submitApplication(): void {
    if (!confirm('Submit this application for review? It can no longer be edited after submission.')) return;
    this.run(this.api.submit(this.applicationId), 'Application submitted for review.');
  }

  deleteDraft(): void {
    if (!confirm('Delete this draft application? This cannot be undone.')) return;
    this.busy.set(true);
    this.error.set(null);
    this.success.set(null);
    this.api.delete(this.applicationId).subscribe({
      next: () => {
        this.busy.set(false);
        void this.router.navigate(['/loans/applications']);
      },
      error: (err) => this.fail(err, 'Failed to delete application.'),
    });
  }

  startReview(): void {
    this.run(this.api.startReview(this.applicationId), 'Application is now under review.');
  }

  toggleApproveForm(): void {
    this.showApproveForm.update((value) => !value);
    this.showRejectForm.set(false);
  }

  toggleRejectForm(): void {
    this.showRejectForm.update((value) => !value);
    this.showApproveForm.set(false);
  }

  approve(): void {
    if (!confirm('Approve this loan application?')) return;
    this.busy.set(true);
    this.error.set(null);
    this.success.set(null);
    this.api.approve(this.applicationId, this.decisionComment().trim()).subscribe({
      next: (res) => {
        this.showApproveForm.set(false);
        this.decisionComment.set('');
        this.apply(res, 'Application approved.');
      },
      error: (err) => this.fail(err, 'Failed to approve application.'),
    });
  }

  reject(): void {
    const reason = this.rejectionReason().trim();
    if (reason === '') {
      this.error.set('A rejection reason is required.');
      this.success.set(null);
      return;
    }
    if (!confirm('Reject this loan application?')) return;
    this.busy.set(true);
    this.error.set(null);
    this.success.set(null);
    this.api.reject(this.applicationId, reason).subscribe({
      next: (res) => {
        this.showRejectForm.set(false);
        this.rejectionReason.set('');
        this.apply(res, 'Application rejected.');
      },
      error: (err) => this.fail(err, 'Failed to reject application.'),
    });
  }

  disburse(): void {
    if (!confirm('Disburse this loan? This creates the loan account and repayment schedule and cannot be undone.')) return;
    this.busy.set(true);
    this.error.set(null);
    this.success.set(null);
    this.api.disburse(this.applicationId).subscribe({
      next: (res) => {
        this.apply(res, `Loan ${res.loan.reference} disbursed.`);
      },
      error: (err) => this.fail(err, 'Failed to disburse loan.'),
    });
  }

  saveRecommendation(): void {
    const payload: RecommendationPayload = {
      recommendation: this.recommendation(),
      score: this.score(),
      note: this.note().trim(),
    };
    this.busy.set(true);
    this.error.set(null);
    this.success.set(null);
    this.api.recommend(this.applicationId, payload).subscribe({
      next: (res) => {
        this.note.set('');
        this.apply(res, 'Recommendation saved.');
      },
      error: (err) => this.fail(err, 'Failed to save recommendation.'),
    });
  }

  addComment(): void {
    const body = this.commentBody().trim();
    if (body === '') {
      this.error.set('Write a comment first.');
      this.success.set(null);
      return;
    }
    this.busy.set(true);
    this.error.set(null);
    this.success.set(null);
    this.api.addComment(this.applicationId, body).subscribe({
      next: (res) => {
        this.commentBody.set('');
        this.apply(res, 'Comment added.');
      },
      error: (err) => this.fail(err, 'Failed to add comment.'),
    });
  }

  updateCollateralField<K extends keyof CollateralFormState>(key: K, value: CollateralFormState[K]): void {
    this.collateralForm.update((form) => ({ ...form, [key]: value }));
  }

  setCurrencyMode(mode: CollateralCurrencyMode): void {
    if (mode === 'NATIONALITY') {
      this.collateralForm.update((form) => ({
        ...form,
        currencyMode: mode,
        currency: this.customerCurrency(),
      }));
      return;
    }
    this.collateralForm.update((form) => ({
      ...form,
      currencyMode: mode,
      currency: isKnownCurrency(form.currency) ? form.currency : this.customerCurrency(),
    }));
  }

  saveCollateral(): void {
    const form = this.collateralForm();
    if (form.description.trim() === '' || form.estimatedValue.trim() === '') {
      this.error.set('Collateral description and estimated value are required.');
      this.success.set(null);
      return;
    }
    const payload: CollateralPayload = {
      type: form.type,
      description: form.description.trim(),
      estimatedValue: form.estimatedValue.trim(),
      currency: form.currencyMode === 'NATIONALITY' ? this.customerCurrency() : form.currency.trim().toUpperCase(),
      status: form.status,
      pledgedAt: form.pledgedAt,
    };
    const editingId = this.editingCollateralId();
    this.busy.set(true);
    this.error.set(null);
    this.success.set(null);
    const request = editingId
      ? this.api.updateCollateral(this.applicationId, editingId, payload)
      : this.api.addCollateral(this.applicationId, payload);
    request.subscribe({
      next: (res) => {
        this.editingCollateralId.set(null);
        this.collateralForm.set(this.emptyCollateralForm(this.customerCurrency()));
        this.apply(res, editingId ? 'Collateral updated.' : 'Collateral added.');
      },
      error: (err) => this.fail(err, 'Failed to save collateral.'),
    });
  }

  editCollateral(collateral: LoanApplicationCollateral): void {
    const nationalCurrency = this.customerCurrency();
    const currency = collateral.currency.toUpperCase();
    this.editingCollateralId.set(collateral.id);
    this.collateralForm.set({
      type: collateral.type,
      description: collateral.description,
      estimatedValue: collateral.estimatedValue,
      currency,
      currencyMode: currency === nationalCurrency ? 'NATIONALITY' : 'MANUAL',
      pledgedAt: collateral.pledgedAt,
      status: collateral.status,
    });
  }

  cancelCollateralEdit(): void {
    this.editingCollateralId.set(null);
    this.collateralForm.set(this.emptyCollateralForm(this.customerCurrency()));
  }

  deleteCollateral(collateral: LoanApplicationCollateral): void {
    if (!confirm(`Remove collateral "${collateral.description}"?`)) return;
    this.busy.set(true);
    this.error.set(null);
    this.success.set(null);
    this.api.deleteCollateral(this.applicationId, collateral.id).subscribe({
      next: () => {
        this.application.update((app) =>
          app ? { ...app, collaterals: app.collaterals.filter((item) => item.id !== collateral.id) } : app,
        );
        if (this.editingCollateralId() === collateral.id) {
          this.cancelCollateralEdit();
        }
        this.busy.set(false);
        this.success.set('Collateral removed.');
      },
      error: (err) => this.fail(err, 'Failed to remove collateral.'),
    });
  }

  private run(request: Observable<{ loanApplication: LoanApplicationDetail }>, message: string): void {
    this.busy.set(true);
    this.error.set(null);
    this.success.set(null);
    request.subscribe({
      next: (res) => this.apply(res, message),
      error: (err) => this.fail(err, 'Action failed.'),
    });
  }

  private apply(result: { loanApplication: LoanApplicationDetail }, message: string): void {
    this.busy.set(false);
    this.application.set(result.loanApplication);
    this.syncNationalityCurrency(result.loanApplication);
    this.error.set(null);
    this.success.set(message);
  }

  private syncNationalityCurrency(app: LoanApplicationDetail): void {
    if (this.editingCollateralId() !== null) {
      return;
    }
    const currency = currencyForCountry(app.customer?.country ?? app.customerDetails?.country);
    this.collateralForm.update((form) =>
      form.currencyMode === 'NATIONALITY' ? { ...form, currency } : form,
    );
  }

  private fail(err: unknown, fallback: string): void {
    this.busy.set(false);
    this.success.set(null);
    this.error.set(this.errorMessage(err, fallback));
  }

  private emptyCollateralForm(currency: string = DEFAULT_CURRENCY): CollateralFormState {
    return {
      type: 'PROPERTY',
      description: '',
      estimatedValue: '',
      currency,
      currencyMode: 'NATIONALITY',
      pledgedAt: new Date().toISOString().slice(0, 10),
      status: 'PLEDGED',
    };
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
