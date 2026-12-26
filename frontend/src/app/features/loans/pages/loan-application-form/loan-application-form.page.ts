import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { CustomersService } from '../../../../core/api/customers.service';
import { LoanApplicationsService } from '../../../../core/api/loan-applications.service';
import { LoanOffersService } from '../../../../core/api/loan-offers.service';
import { DEFAULT_CURRENCY, currencyForCountry } from '../../../../core/data/currencies';
import { Customer } from '../../../../core/models/customer.model';
import { CustomerSummary, OfferSummary } from '../../../../core/models/loan-application.model';
import { LoanOffer } from '../../../../core/models/loan-offer.model';

@Component({
  selector: 'app-loan-application-form-page',
  imports: [ReactiveFormsModule, RouterLink],
  templateUrl: './loan-application-form.page.html',
})
export class LoanApplicationFormPage {
  private readonly fb = inject(FormBuilder);
  private readonly api = inject(LoanApplicationsService);
  private readonly customersApi = inject(CustomersService);
  private readonly offersApi = inject(LoanOffersService);
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);

  readonly id = signal<string | null>(this.route.snapshot.paramMap.get('id'));
  readonly isEdit = () => this.id() !== null;
  readonly loading = signal(false);
  readonly saving = signal(false);
  readonly error = signal<string | null>(null);
  readonly customers = signal<Customer[]>([]);
  readonly offers = signal<LoanOffer[]>([]);
  readonly currentCustomer = signal<CustomerSummary | null>(null);
  readonly currentOffer = signal<OfferSummary | null>(null);
  readonly currency = signal(DEFAULT_CURRENCY);
  readonly defaultCurrency = DEFAULT_CURRENCY;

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
    this.form.controls.customerId.valueChanges.subscribe((customerId) => this.syncCurrency(customerId));
    this.customersApi.list({ status: 'ACTIVE', limit: 100 }).subscribe({
      next: (res) => this.customers.set(res.items),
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
        this.currency.set(currencyForCountry(loanApplication.customer?.country));
        this.form.patchValue({
          customerId: loanApplication.customer?.id ?? '',
          loanOfferId: loanApplication.loanOffer?.id ?? '',
          requestedAmount: loanApplication.requestedAmount,
          requestedTermMonths: loanApplication.requestedTermMonths,
          purpose: loanApplication.purpose,
        });
        this.form.controls.customerId.disable();
      },
      error: (err) => {
        this.loading.set(false);
        this.error.set(this.errorMessage(err, 'Failed to load loan application.'));
      },
    });
  }

  private syncCurrency(customerId: string): void {
    const customer = this.customers().find((item) => item.id === customerId);
    this.currency.set(currencyForCountry(customer?.country ?? this.currentCustomer()?.country));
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
