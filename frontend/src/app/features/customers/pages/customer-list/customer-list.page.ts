import { Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { CustomersService } from '../../../../core/api/customers.service';
import { AuthService } from '../../../../core/auth/auth.service';
import { currencyForCountry } from '../../../../core/data/currencies';
import { CUSTOMER_STATUS_LABELS, Customer } from '../../../../core/models/customer.model';
import { UserRole } from '../../../../core/models/role';
import { MoneyPipe } from '../../../../core/pipes/money.pipe';
import { TranslatePipe } from '../../../../core/i18n/translate.pipe';

@Component({
  selector: 'app-customer-list-page',
  imports: [FormsModule, MoneyPipe, RouterLink, TranslatePipe],
  templateUrl: './customer-list.page.html',
})
export class CustomerListPage {
  readonly statusLabels = CUSTOMER_STATUS_LABELS;
  private readonly api = inject(CustomersService);
  private readonly auth = inject(AuthService);
  readonly customers = signal<Customer[]>([]);
  readonly q = signal('');
  readonly loading = signal(false);
  readonly error = signal<string | null>(null);
  readonly currencyFor = (country: string | null | undefined) => currencyForCountry(country);
  readonly canEdit = () => this.auth.hasAnyRole([UserRole.LoanOfficer, UserRole.LendingManager, UserRole.Admin]);
  readonly canArchive = () => this.auth.hasAnyRole([UserRole.LendingManager, UserRole.Admin]);

  constructor() { this.load(); }

  load(): void {
    this.loading.set(true); this.error.set(null);
    this.api.list({ q: this.q(), limit: 50 }).subscribe({
      next: (res) => { this.customers.set(res.items); this.loading.set(false); },
      error: (err) => { this.error.set(err?.error?.message ?? 'Failed to load customers.'); this.loading.set(false); },
    });
  }

  archive(c: Customer): void {
    if (!confirm(`Archive ${c.firstName} ${c.lastName}?`)) return;
    this.api.archive(c.id).subscribe({ next: () => this.load(), error: (err) => this.error.set(err?.error?.message ?? 'Archive failed.') });
  }
}
