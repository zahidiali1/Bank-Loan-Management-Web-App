import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { CustomersService } from '../../../../core/api/customers.service';
import { LoanOffersService } from '../../../../core/api/loan-offers.service';
import { LoanSimulationsService } from '../../../../core/api/loan-simulations.service';
import { Customer } from '../../../../core/models/customer.model';
import { LoanOffer } from '../../../../core/models/loan-offer.model';
import {
  ComparisonResult,
  SimulationResult,
} from '../../../../core/models/loan-simulation.model';

@Component({
  selector: 'app-loan-simulator-page',
  imports: [ReactiveFormsModule],
  templateUrl: './loan-simulator.page.html',
})
export class LoanSimulatorPage {
  private readonly fb = inject(FormBuilder);
  private readonly customersApi = inject(CustomersService);
  private readonly offersApi = inject(LoanOffersService);
  private readonly simulations = inject(LoanSimulationsService);

  readonly customers = signal<Customer[]>([]);
  readonly offers = signal<LoanOffer[]>([]);
  readonly result = signal<SimulationResult | null>(null);
  readonly comparison = signal<ComparisonResult | null>(null);
  readonly error = signal<string | null>(null);
  readonly loading = signal(false);
  readonly comparing = signal(false);

  readonly form = this.fb.nonNullable.group({
    customerId: ['', Validators.required],
    offerId: ['', Validators.required],
    amount: ['10000.00', [Validators.required, Validators.pattern(/^\d+(\.\d{1,2})?$/)]],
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
    this.result.set(null);
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.loading.set(true);
    this.simulations.simulate(this.simulatePayload()).subscribe({
      next: (res) => {
        this.result.set(res);
        this.loading.set(false);
      },
      error: (err) => {
        this.error.set(err?.error?.message ?? 'Simulation failed.');
        this.loading.set(false);
      },
    });
  }

  compare(): void {
    this.error.set(null);
    this.comparison.set(null);
    const customerId = this.form.controls.customerId.value;
    if (!customerId || this.form.controls.amount.invalid || this.form.controls.termMonths.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.comparing.set(true);
    this.simulations.compare(this.comparePayload()).subscribe({
      next: (res) => {
        this.comparison.set(res);
        this.comparing.set(false);
      },
      error: (err) => {
        this.error.set(err?.error?.message ?? 'Comparison failed.');
        this.comparing.set(false);
      },
    });
  }

  useOffer(offerId: string, amount: string, termMonths: number): void {
    this.form.patchValue({ offerId, amount, termMonths });
    this.simulate();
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
