import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { CustomersService } from '../../../../core/api/customers.service';
import { LoanOffersService } from '../../../../core/api/loan-offers.service';
import { LoanSimulationsService } from '../../../../core/api/loan-simulations.service';
import { CURRENCIES, CurrencyOption, isKnownCurrency } from '../../../../core/data/currencies';
import { I18nService } from '../../../../core/i18n/i18n.service';
import { MoneyPipe } from '../../../../core/pipes/money.pipe';
import { TranslatePipe } from '../../../../core/i18n/translate.pipe';
import { Customer } from '../../../../core/models/customer.model';
import { LOAN_OFFER_TYPE_LABELS, LoanOffer } from '../../../../core/models/loan-offer.model';
import { DisplayCurrencyService } from '../../../../core/services/display-currency.service';
import {
  ComparisonResult,
  EligibilityReason,
  SimulationResult,
} from '../../../../core/models/loan-simulation.model';

interface SimulationApiError {
  error?: { message?: string; errors?: Record<string, string | string[]> };
}

@Component({
  selector: 'app-loan-simulator-page',
  imports: [MoneyPipe, ReactiveFormsModule, TranslatePipe],
  templateUrl: './loan-simulator.page.html',
})
export class LoanSimulatorPage {
  private readonly fb = inject(FormBuilder);
  private readonly customersApi = inject(CustomersService);
  private readonly offersApi = inject(LoanOffersService);
  private readonly simulations = inject(LoanSimulationsService);
  private readonly displayCurrency = inject(DisplayCurrencyService);
  private readonly i18n = inject(I18nService);

  readonly customers = signal<Customer[]>([]);
  readonly offers = signal<LoanOffer[]>([]);
  readonly result = signal<SimulationResult | null>(null);
  readonly comparison = signal<ComparisonResult | null>(null);
  readonly rejection = signal<{ context: string; reasons: EligibilityReason[] } | null>(null);
  readonly error = signal<string | null>(null);
  readonly loading = signal(false);
  readonly comparing = signal(false);
  readonly currency = signal(this.displayCurrency.displayCurrency());
  readonly currencyOptions: readonly CurrencyOption[] = CURRENCIES;
  readonly typeLabels: Record<string, string> = LOAN_OFFER_TYPE_LABELS;
  readonly isKnownCurrency = isKnownCurrency;

  readonly form = this.fb.nonNullable.group({
    customerId: ['', Validators.required],
    offerId: ['', Validators.required],
    amount: ['10000.00', [Validators.required, Validators.min(0.01), Validators.pattern(/^\d+(\.\d{1,2})?$/)]],
    termMonths: [24, [Validators.required, Validators.min(1), Validators.max(600)]],
  });

  constructor() {
    this.customersApi.list({ limit: 100 }).subscribe({
      next: (res) => this.customers.set(res.items.filter((c) => c.status === 'ACTIVE')),
      error: () => this.error.set('Failed to load customers.'),
    });
    this.offersApi.list({ active: 'true', limit: 100 }).subscribe({
      next: (res) => this.offers.set(res.items),
      error: () => this.error.set('Failed to load loan offers.'),
    });
  }

  simulate(): void {
    this.error.set(null);
    this.rejection.set(null);
    this.result.set(null);
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      this.reject(true, this.formReasons(true));
      return;
    }
    this.loading.set(true);
    this.simulations.simulate(this.simulatePayload()).subscribe({
      next: (res) => {
        this.result.set(res);
        this.loading.set(false);
      },
      error: (err) => {
        this.reject(true, this.reasonsFromError(err, 'The simulation could not be completed.'));
        this.loading.set(false);
      },
    });
  }

  compare(): void {
    this.error.set(null);
    this.rejection.set(null);
    this.comparison.set(null);
    const customerId = this.form.controls.customerId.value;
    if (!customerId || this.form.controls.amount.invalid || this.form.controls.termMonths.invalid) {
      this.form.markAllAsTouched();
      this.reject(false, this.formReasons(false));
      return;
    }
    this.comparing.set(true);
    this.simulations.compare(this.comparePayload()).subscribe({
      next: (res) => {
        this.comparison.set(res);
        this.comparing.set(false);
      },
      error: (err) => {
        this.reject(false, this.reasonsFromError(err, 'The comparison could not be completed.'));
        this.comparing.set(false);
      },
    });
  }

  useOffer(offerId: string, amount: string, termMonths: number): void {
    this.form.patchValue({ offerId, amount, termMonths });
    this.simulate();
  }

  private reject(needsOffer: boolean, reasons: EligibilityReason[]): void {
    if (reasons.length === 0) {
      reasons = [{ code: 'NOT_ELIGIBLE', message: 'This request does not meet the requirements.' }];
    }
    this.rejection.set({ context: this.context(needsOffer), reasons });
  }

  onCurrencyChange(event: Event): void {
    const code = ((event.target as HTMLSelectElement).value ?? '').trim().toUpperCase();
    if (isKnownCurrency(code)) {
      this.currency.set(code);
    }
  }

  private context(needsOffer: boolean): string {
    const values = this.form.getRawValue();
    const customer = this.customers().find((c) => c.id === values.customerId);
    const offer = this.offers().find((o) => o.id === values.offerId);
    const who = customer ? `${customer.firstName} ${customer.lastName}` : this.i18n.t('Selected customer');
    if (needsOffer && offer) {
      return `${this.i18n.t('Simulation')} · ${offer.name} · ${who}`;
    }
    return `${this.i18n.t('Offer comparison')} · ${who}`;
  }

  private formReasons(needsOffer: boolean): EligibilityReason[] {
    const c = this.form.controls;
    const reasons: EligibilityReason[] = [];
    if (c.customerId.invalid) {
      reasons.push({ code: 'CUSTOMER_REQUIRED', message: 'Please choose a customer.' });
    }
    if (needsOffer && c.offerId.invalid) {
      reasons.push({ code: 'OFFER_REQUIRED', message: 'Please choose a loan offer.' });
    }
    if (c.amount.hasError('required')) {
      reasons.push({ code: 'AMOUNT_REQUIRED', message: 'Amount is required.' });
    } else if (c.amount.hasError('pattern') || c.amount.hasError('min')) {
      reasons.push({ code: 'AMOUNT_INVALID', message: 'Amount must be greater than zero, with at most 2 decimals.' });
    }
    if (c.termMonths.invalid) {
      reasons.push({ code: 'TERM_INVALID', message: 'Term must be between 1 and 600 months.' });
    }

    return reasons;
  }

  private reasonsFromError(err: unknown, fallback: string): EligibilityReason[] {
    const api = err as SimulationApiError | null;
    const errors = api?.error?.errors;
    const reasons: EligibilityReason[] = [];
    if (errors && typeof errors === 'object') {
      for (const [field, value] of Object.entries(errors)) {
        const messages = Array.isArray(value) ? value : [value];
        for (const message of messages) {
          reasons.push({ code: field, message: String(message) });
        }
      }
    }

    return reasons.length > 0
      ? reasons
      : [{ code: 'SIMULATION_ERROR', message: api?.error?.message ?? fallback }];
  }

  private simulatePayload(): { customerId: string; offerId: string; amount: string; termMonths: number } {
    const raw = this.form.getRawValue();
    return { customerId: raw.customerId, offerId: raw.offerId, amount: raw.amount, termMonths: Number(raw.termMonths) };
  }

  private comparePayload(): { customerId: string; amount: string; termMonths: number } {
    const raw = this.form.getRawValue();
    return { customerId: raw.customerId, amount: raw.amount, termMonths: Number(raw.termMonths) };
  }
}
