import { Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { CustomersService } from '../../../../core/api/customers.service';

@Component({
  selector: 'app-customer-form-page',
  imports: [ReactiveFormsModule, RouterLink],
  templateUrl: './customer-form.page.html',
})
export class CustomerFormPage {
  private readonly fb = inject(FormBuilder);
  private readonly api = inject(CustomersService);
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);

  readonly id = signal<string | null>(this.route.snapshot.paramMap.get('id'));
  readonly isEdit = () => this.id() !== null;
  readonly loading = signal(false);
  readonly error = signal<string | null>(null);

  readonly form = this.fb.nonNullable.group({
    firstName: ['', Validators.required],
    lastName: ['', Validators.required],
    email: [''],
    phone: [''],
    dateOfBirth: ['', Validators.required],
    nationalId: ['', Validators.required],
    externalRef: [''],
    addressLine1: ['', Validators.required],
    addressLine2: [''],
    city: ['', Validators.required],
    country: ['', Validators.required],
    employmentStatus: ['EMPLOYED', Validators.required],
    employerName: [''],
    monthlyIncome: ['0.00', Validators.required],
    monthlyDebts: ['0.00', Validators.required],
    creditScore: [''],
    notes: [''],
  });

  constructor() {
    const id = this.id();
    if (id) {
      this.loading.set(true);
      this.api.get(id).subscribe({
        next: ({ customer }) => {
          this.form.patchValue({
            ...customer,
            email: customer.email ?? '',
            phone: customer.phone ?? '',
            externalRef: customer.externalRef ?? '',
            addressLine2: customer.addressLine2 ?? '',
            employerName: customer.employerName ?? '',
            creditScore: customer.creditScore?.toString() ?? '',
            notes: customer.notes ?? '',
          });
          this.loading.set(false);
        },
        error: () => { this.error.set('Failed to load customer.'); this.loading.set(false); },
      });
    }
  }

  save(): void {
    this.error.set(null);
    if (this.form.invalid) { this.form.markAllAsTouched(); return; }
    const raw = this.form.getRawValue();
    const payload: any = { ...raw, creditScore: raw.creditScore === '' ? null : Number(raw.creditScore) };
    Object.keys(payload).forEach((k) => { if (payload[k] === '') payload[k] = null; });
    // required strings should not be nulled
    ['firstName','lastName','dateOfBirth','nationalId','addressLine1','city','country','employmentStatus','monthlyIncome','monthlyDebts'].forEach(k => { if (payload[k] === null) payload[k] = ''; });

    this.loading.set(true);
    const req = this.isEdit() ? this.api.update(this.id()!, payload) : this.api.create(payload);
    req.subscribe({
      next: () => { this.loading.set(false); void this.router.navigate(['/customers']); },
      error: (err) => { this.loading.set(false); this.error.set(err?.error?.message ?? 'Save failed.'); },
    });
  }
}
