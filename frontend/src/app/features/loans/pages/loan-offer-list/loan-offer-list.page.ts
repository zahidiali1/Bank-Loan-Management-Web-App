import { Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { LoanOffersService } from '../../../../core/api/loan-offers.service';
import { AuthService } from '../../../../core/auth/auth.service';
import { DEFAULT_CURRENCY } from '../../../../core/data/currencies';
import { LoanOffer } from '../../../../core/models/loan-offer.model';
import { UserRole } from '../../../../core/models/role';

@Component({
  selector: 'app-loan-offer-list-page',
  imports: [FormsModule, RouterLink],
  templateUrl: './loan-offer-list.page.html',
})
export class LoanOfferListPage {
  private readonly api = inject(LoanOffersService);
  private readonly auth = inject(AuthService);
  readonly items = signal<LoanOffer[]>([]);
  readonly q = signal('');
  readonly loading = signal(false);
  readonly error = signal<string | null>(null);
  readonly defaultCurrency = DEFAULT_CURRENCY;
  readonly canManage = () => this.auth.hasAnyRole([UserRole.LendingManager, UserRole.Admin]);

  constructor() { this.load(); }
  load(): void {
    this.loading.set(true); this.error.set(null);
    this.api.list({ q: this.q(), limit: 50 }).subscribe({
      next: (r) => { this.items.set(r.items); this.loading.set(false); },
      error: (err) => { this.error.set(err?.error?.message ?? 'Failed to load loan offers.'); this.loading.set(false); },
    });
  }
  toggle(o: LoanOffer): void {
    const req = o.isActive ? this.api.deactivate(o.id) : this.api.activate(o.id);
    req.subscribe({ next: () => this.load(), error: (err) => this.error.set(err?.error?.message ?? 'Action failed.') });
  }
}
