import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { LoanOffersService } from '../../../../core/api/loan-offers.service';
import { CURRENCIES, CurrencyOption, isKnownCurrency } from '../../../../core/data/currencies';
import { DisplayCurrencyService } from '../../../../core/services/display-currency.service';
import { TranslatePipe } from '../../../../core/i18n/translate.pipe';

@Component({
  selector: 'app-loan-offer-form-page',
  imports: [ReactiveFormsModule, RouterLink, TranslatePipe],
  templateUrl: './loan-offer-form.page.html',
})
export class LoanOfferFormPage {
  private readonly fb = inject(FormBuilder);
  private readonly api = inject(LoanOffersService);
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  private readonly displayCurrency = inject(DisplayCurrencyService);
  readonly id = signal<string | null>(this.route.snapshot.paramMap.get('id'));
  readonly isEdit = () => this.id() !== null;
  readonly loading = signal(false);
  readonly error = signal<string | null>(null);
  readonly currencies: readonly CurrencyOption[] = CURRENCIES;
  readonly isKnownCurrency = isKnownCurrency;

  readonly form = this.fb.nonNullable.group({
    name: ['', Validators.required],
    slug: ['', Validators.required],
    type: ['PERSONAL', Validators.required],
    currency: [this.defaultCurrency(), Validators.required],
    description: [''],
    annualInterestRate: ['0.00', Validators.required],
    minAmount: ['0.00', Validators.required],
    maxAmount: ['0.00', Validators.required],
    minTermMonths: [6, Validators.required],
    maxTermMonths: [60, Validators.required],
    processingFeeRate: ['0.00'],
    processingFeeFixed: ['0.00'],
    minMonthlyIncome: [''],
    maxDebtToIncomeRatio: [''],
    minCreditScore: [''],
    minAge: [''],
    employmentRequired: [false],
    collateralRequired: [false],
    isActive: [true],
  });

  constructor() {
    const id = this.id();
    if (id) {
      this.loading.set(true);
      this.api.get(id).subscribe({ next: ({ loanOffer }) => {
        this.form.patchValue({
          ...loanOffer,
          currency: loanOffer.currency || 'MAD',
          description: loanOffer.description ?? '',
          minMonthlyIncome: loanOffer.minMonthlyIncome ?? '',
          maxDebtToIncomeRatio: loanOffer.maxDebtToIncomeRatio ?? '',
          minCreditScore: loanOffer.minCreditScore?.toString() ?? '',
          minAge: loanOffer.minAge?.toString() ?? '',
        } as any);
        this.loading.set(false);
      }, error: () => { this.error.set('Failed to load loan offer.'); this.loading.set(false); } });
    }
  }

  save(): void {
    this.error.set(null);
    if (this.form.invalid) { this.form.markAllAsTouched(); return; }
    const raw = this.form.getRawValue();
    const payload: any = { ...raw,
      currency: raw.currency.toUpperCase(),
      minTermMonths: Number(raw.minTermMonths), maxTermMonths: Number(raw.maxTermMonths),
      minCreditScore: raw.minCreditScore === '' ? null : Number(raw.minCreditScore),
      minAge: raw.minAge === '' ? null : Number(raw.minAge),
      minMonthlyIncome: raw.minMonthlyIncome === '' ? null : raw.minMonthlyIncome,
      maxDebtToIncomeRatio: raw.maxDebtToIncomeRatio === '' ? null : raw.maxDebtToIncomeRatio,
      description: raw.description === '' ? null : raw.description,
    };
    this.loading.set(true);
    const req = this.isEdit() ? this.api.update(this.id()!, payload) : this.api.create(payload);
    req.subscribe({ next: () => { this.loading.set(false); void this.router.navigate(['/loans/offers']); }, error: (err) => { this.loading.set(false); this.error.set(err?.error?.message ?? 'Save failed.'); } });
  }

  private defaultCurrency(): string {
    return this.displayCurrency.displayCurrency();
  }
}
