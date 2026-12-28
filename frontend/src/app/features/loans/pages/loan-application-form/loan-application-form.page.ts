import { Component, computed, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { CustomersService } from '../../../../core/api/customers.service';
import { LoanApplicationsService } from '../../../../core/api/loan-applications.service';
import { LoanOffersService } from '../../../../core/api/loan-offers.service';
import {
  CURRENCIES,
  CurrencyOption,
  DEFAULT_CURRENCY,
  currencyForCountry,
  currencyName,
  isKnownCurrency,
  lookupCurrencyForCountry,
} from '../../../../core/data/currencies';
import { Customer } from '../../../../core/models/customer.model';
import { CustomerSummary, OfferSummary } from '../../../../core/models/loan-application.model';
import { LOAN_OFFER_TYPE_LABELS, LoanOffer } from '../../../../core/models/loan-offer.model';
import { DisplayCurrencyService } from '../../../../core/services/display-currency.service';

type ApplicationCurrencyMode = 'NATIONALITY' | 'MANUAL';
import { MoneyPipe } from '../../../../core/pipes/money.pipe';
import { TranslatePipe } from '../../../../core/i18n/translate.pipe';
import { I18nService } from '../../../../core/i18n/i18n.service';

@Component({
  selector: 'app-loan-application-form-page',
  imports: [MoneyPipe, ReactiveFormsModule, RouterLink, TranslatePipe],
  templateUrl: './loan-application-form.page.html',
  styleUrl: './loan-application-form.page.scss',
})
export class LoanApplicationFormPage {
  private readonly fb = inject(FormBuilder);
  private readonly api = inject(LoanApplicationsService);
  private readonly customersApi = inject(CustomersService);
  private readonly offersApi = inject(LoanOffersService);
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  private readonly displayCurrency = inject(DisplayCurrencyService);
  private readonly i18n = inject(I18nService);

  readonly id = signal<string | null>(this.route.snapshot.paramMap.get('id'));
  readonly isEdit = () => this.id() !== null;
  readonly loading = signal(false);
  readonly saving = signal(false);
  readonly error = signal<string | null>(null);
  readonly customers = signal<Customer[]>([]);
  readonly offers = signal<LoanOffer[]>([]);
  readonly currentCustomer = signal<CustomerSummary | null>(null);
  readonly currentOffer = signal<OfferSummary | null>(null);
  readonly currency = signal(this.preferredCurrency());
  readonly currencyMode = signal<ApplicationCurrencyMode>('MANUAL');
  readonly nationalityCurrency = signal(DEFAULT_CURRENCY);
  private readonly hintKey = signal("Select a customer to use their country's currency.");
  private readonly hintParams = signal<Record<string, string | number> | undefined>(undefined);
  readonly nationalityCurrencyHint = computed(() => this.i18n.t(this.hintKey(), this.hintParams()));
  readonly currencyOptions: readonly CurrencyOption[] = CURRENCIES;
  readonly defaultCurrency = DEFAULT_CURRENCY;
  readonly typeLabels: Record<string, string> = LOAN_OFFER_TYPE_LABELS;
  readonly isKnownCurrency = isKnownCurrency;

  readonly form = this.fb.nonNullable.group({
    customerId: ['', Validators.required],
    loanOfferId: ['', Validators.required],
    requestedAmount: ['', [Validators.required, Validators.pattern(/^(?!0+(\.0+)?$)\d+(\.\d{1,2})?$/)]],
    requestedTermMonths: [24, [Validators.required, Validators.min(1), Validators.max(600)]],
    purpose: ['', [Validators.required, Validators.maxLength(255)]],
  });

  readonly selectedOffer = (): LoanOffer | null => {
    const offerId = this.form.controls.loanOfferId.value;
    return this.offers().find((offer) => offer.id === offerId) ?? null;
  };

  constructor() {
    this.form.controls.customerId.valueChanges.subscribe((customerId) => this.syncCustomerCurrency(customerId));
    this.customersApi.list({ status: 'ACTIVE', limit: 100 }).subscribe({
      next: (res) => {
        this.customers.set(res.items);
        this.syncCustomerCurrency(this.form.controls.customerId.value);
      },
      error: () => this.error.set('Failed to load customers.'),
    });
    this.offersApi.list({ active: 'true', limit: 100 }).subscribe({
      next: (res) => this.offers.set(res.items),
      error: () => this.error.set('Failed to load loan offers.'),
    });

    const id = this.id();
    if (id) {
      this.loadApplication(id);
    }
  }

  isOfferInList(offerId: string): boolean {
    return this.offers().some((offer) => offer.id === offerId);
  }

  setCurrencyMode(mode: ApplicationCurrencyMode): void {
    this.currencyMode.set(mode);
    if (mode === 'NATIONALITY' || !isKnownCurrency(this.currency())) {
      this.currency.set(this.nationalityCurrency());
    }
  }

  onManualCurrencyChange(event: Event): void {
    const code = ((event.target as HTMLSelectElement).value ?? '').trim().toUpperCase();
    if (isKnownCurrency(code)) {
      this.currency.set(code);
    }
  }

  save(): void {
    this.error.set(null);
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }

    const raw = this.form.getRawValue();
    const payload = {
      customerId: raw.customerId,
      loanOfferId: raw.loanOfferId,
      requestedAmount: raw.requestedAmount.trim(),
      currency: this.currencyMode() === 'NATIONALITY' ? this.nationalityCurrency() : this.currency(),
      requestedTermMonths: Number(raw.requestedTermMonths),
      purpose: raw.purpose.trim(),
    };

    this.saving.set(true);
    const request = this.isEdit()
      ? this.api.update(this.id()!, payload)
      : this.api.create(payload);

    request.subscribe({
      next: ({ loanApplication }) => {
        this.saving.set(false);
        void this.router.navigate(['/loans/applications', loanApplication.id]);
      },
      error: (err) => {
        this.saving.set(false);
        this.error.set(this.errorMessage(err, 'Failed to save loan application.'));
      },
    });
  }

  private loadApplication(id: string): void {
    this.loading.set(true);
    this.api.get(id).subscribe({
      next: ({ loanApplication }) => {
        this.loading.set(false);
        if (loanApplication.status !== 'DRAFT') {
          void this.router.navigate(['/loans/applications', id]);
          return;
        }
        this.currentCustomer.set(loanApplication.customer);
        this.currentOffer.set(loanApplication.loanOffer);
        this.form.patchValue({
          customerId: loanApplication.customer?.id ?? '',
          loanOfferId: loanApplication.loanOffer?.id ?? '',
          requestedAmount: loanApplication.requestedAmount,
          requestedTermMonths: loanApplication.requestedTermMonths,
          purpose: loanApplication.purpose,
        });
        this.form.controls.customerId.disable();
        this.syncCustomerCurrency(loanApplication.customer?.id ?? '');
        const savedCurrency = (loanApplication.currency || DEFAULT_CURRENCY).trim().toUpperCase();
        this.currencyMode.set(savedCurrency === this.nationalityCurrency() ? 'NATIONALITY' : 'MANUAL');
        this.currency.set(savedCurrency);
      },
      error: (err) => {
        this.loading.set(false);
        this.error.set(this.errorMessage(err, 'Failed to load loan application.'));
      },
    });
  }

  private syncCustomerCurrency(customerId: string): void {
    const selected = this.customers().find((item) => item.id === customerId)
      ?? (this.currentCustomer()?.id === customerId ? this.currentCustomer() : null);
    const country = (selected?.country ?? '').trim();
    const derived = currencyForCountry(country);
    this.nationalityCurrency.set(derived);

    if (customerId === '' || !selected) {
      this.hintKey.set("Select a customer to use their country's currency.");
      this.hintParams.set(undefined);
    } else if (country === '') {
      this.hintKey.set('No country on file for this customer — using {derived}.');
      this.hintParams.set({ derived });
    } else if (lookupCurrencyForCountry(country)) {
      this.hintKey.set('Based on customer country "{country}" → {derived} ({name}).');
      this.hintParams.set({ country, derived, name: currencyName(derived) });
    } else {
      this.hintKey.set('No currency mapped for "{country}" — using {derived}.');
      this.hintParams.set({ country, derived });
    }

    if (this.currencyMode() === 'NATIONALITY') {
      this.currency.set(derived);
    }
  }

  private preferredCurrency(): string {
    return this.displayCurrency.displayCurrency();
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
