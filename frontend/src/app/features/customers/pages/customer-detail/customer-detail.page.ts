import { Component, inject, signal } from '@angular/core';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { CustomersService } from '../../../../core/api/customers.service';
import { currencyForCountry } from '../../../../core/data/currencies';
import { TranslatePipe } from '../../../../core/i18n/translate.pipe';
import { CUSTOMER_STATUS_LABELS, Customer, EMPLOYMENT_STATUS_LABELS } from '../../../../core/models/customer.model';
import { MoneyPipe } from '../../../../core/pipes/money.pipe';

@Component({
  selector: 'app-customer-detail-page',
  imports: [MoneyPipe, RouterLink, TranslatePipe],
  template: `
    <section class="page-header">
      <div>
        <p class="eyebrow">{{ 'Phase 3' | t }}</p>
        <h2 class="page-title">{{ 'Customer details' | t }}</h2>
      </div>
      <a routerLink="/customers" class="btn btn-outline-secondary">{{ 'Back' | t }}</a>
    </section>
    <div class="card border-0 shadow-sm">
      <div class="card-body">
        @if (error()) { <div class="alert alert-danger py-2">{{ error() | t }}</div> }
        @if (c(); as customer) {
          <div class="d-flex justify-content-between align-items-start mb-3">
            <div>
              <h3 class="h5 mb-1">{{ customer.firstName }} {{ customer.lastName }}</h3>
              <div class="text-secondary">{{ (customer.email || 'No email') | t }} · {{ customer.nationalId }}</div>
            </div>
            <span class="badge" [class.text-bg-success]="customer.status === 'ACTIVE'" [class.text-bg-secondary]="customer.status !== 'ACTIVE'">{{ statusLabels[customer.status] | t }}</span>
          </div>
          <div class="row g-3">
            <div class="col-md-4"><div class="text-secondary small">{{ 'Phone' | t }}</div><div>{{ customer.phone || '—' }}</div></div>
            <div class="col-md-4"><div class="text-secondary small">{{ 'Date of birth' | t }}</div><div>{{ customer.dateOfBirth }}</div></div>
            <div class="col-md-4"><div class="text-secondary small">{{ 'Employment' | t }}</div><div>{{ employmentLabels[customer.employmentStatus] | t }}</div></div>
            <div class="col-md-4"><div class="text-secondary small">{{ 'Monthly income' | t }}</div><div>{{ customer.monthlyIncome | money: currencyFor(customer.country) }}</div></div>
            <div class="col-md-4"><div class="text-secondary small">{{ 'Monthly debts' | t }}</div><div>{{ customer.monthlyDebts | money: currencyFor(customer.country) }}</div></div>
            <div class="col-md-4"><div class="text-secondary small">{{ 'Credit score' | t }}</div><div>{{ customer.creditScore ?? '—' }}</div></div>
            <div class="col-md-8"><div class="text-secondary small">{{ 'Address' | t }}</div><div>{{ customer.addressLine1 }} {{ customer.addressLine2 || '' }}, {{ customer.city }}, {{ customer.country }}</div></div>
            <div class="col-12"><div class="text-secondary small">{{ 'Notes' | t }}</div><div>{{ customer.notes || '—' }}</div></div>
          </div>
          <div class="mt-4"><a class="btn btn-primary" [routerLink]="['/customers', customer.id, 'edit']">{{ 'Edit' | t }}</a></div>
        } @else { <p class="text-secondary">{{ 'Loading...' | t }}</p> }
      </div>
    </div>
  `,
})
export class CustomerDetailPage {
  private readonly api = inject(CustomersService);
  private readonly route = inject(ActivatedRoute);
  readonly c = signal<Customer | null>(null);
  readonly error = signal<string | null>(null);
  readonly currencyFor = currencyForCountry;
  readonly statusLabels = CUSTOMER_STATUS_LABELS;
  readonly employmentLabels = EMPLOYMENT_STATUS_LABELS;

  constructor() {
    const id = this.route.snapshot.paramMap.get('id');
    if (id) {
      this.api.get(id).subscribe({
        next: (r) => this.c.set(r.customer),
        error: () => this.error.set('Failed to load customer.'),
      });
    }
  }
}
