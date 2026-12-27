import { Component, inject, signal } from '@angular/core';
import { AbstractControl, FormBuilder, ReactiveFormsModule, ValidationErrors, ValidatorFn, Validators } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { CustomersService } from '../../../../core/api/customers.service';
import {
  DEFAULT_CURRENCY,
  currencyForCountry,
  currencyForCountryCode,
} from '../../../../core/data/currencies';
import { loadLocations } from '../../../../core/data/locations';
import { CountryGroup, LocationDataset, OTHER_VALUE } from '../../../../core/models/location.model';
import { Customer } from '../../../../core/models/customer.model';
import { TranslatePipe } from '../../../../core/i18n/translate.pipe';

const minimumAge = 21;

const ageValidator: ValidatorFn = (control: AbstractControl): ValidationErrors | null => {
  const value = control.value;
  if (typeof value !== 'string' || value === '') {
    return null;
  }
  const birth = new Date(`${value}T00:00:00`);
  if (Number.isNaN(birth.getTime())) {
    return { invalidDate: true };
  }
  const today = new Date();
  let age = today.getFullYear() - birth.getFullYear();
  const monthDiff = today.getMonth() - birth.getMonth();
  if (monthDiff < 0 || (monthDiff === 0 && today.getDate() < birth.getDate())) {
    --age;
  }
  return age < minimumAge ? { underAge: true } : null;
};

@Component({
  selector: 'app-customer-form-page',
  imports: [ReactiveFormsModule, RouterLink, TranslatePipe],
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
  readonly otherValue = OTHER_VALUE;

  readonly countryGroups = signal<CountryGroup[]>([]);
  readonly cities = signal<string[]>([]);
  readonly locationsLoading = signal(true);
  readonly currency = signal(DEFAULT_CURRENCY);

  private locations: LocationDataset | null = null;

  readonly form = this.fb.nonNullable.group({
    firstName: ['', Validators.required],
    lastName: ['', Validators.required],
    email: [''],
    phone: [''],
    dateOfBirth: ['', [Validators.required, ageValidator]],
    nationalId: ['', Validators.required],
    externalRef: [''],
    addressLine1: ['', Validators.required],
    addressLine2: [''],
    city: ['', Validators.required],
    country: ['', Validators.required],
    customCity: [''],
    customCountry: [''],
    employmentStatus: ['EMPLOYED', Validators.required],
    employerName: [''],
    monthlyIncome: ['0.00', Validators.required],
    monthlyDebts: ['0.00', Validators.required],
    creditScore: [''],
    notes: [''],
  });

  readonly isOtherCountry = () => this.form.controls.country.value === OTHER_VALUE;
  readonly isOtherCity = () => this.form.controls.city.value === OTHER_VALUE;
  readonly underAge = () => this.form.controls.dateOfBirth.hasError('underAge');
  readonly showEmployerName = () => ['EMPLOYED', 'RETIRED'].includes(this.form.controls.employmentStatus.value);
  readonly employerNameLabel = () =>
    this.form.controls.employmentStatus.value === 'RETIRED' ? 'Ex-Employer name' : 'Employer name';

  constructor() {
    this.form.controls.country.valueChanges.subscribe((code) => this.onCountryChange(code));
    this.form.controls.city.valueChanges.subscribe(() => this.syncCustomValidators());
    this.form.controls.employmentStatus.valueChanges.subscribe(() => this.syncEmployerName());
    this.form.valueChanges.subscribe(() => this.syncCurrency());

    const id = this.id();
    if (id) {
      this.loading.set(true);
      this.api.get(id).subscribe({
        next: ({ customer }) => {
          this.patchCustomer(customer);
          this.loading.set(false);
        },
        error: () => { this.error.set('Failed to load customer.'); this.loading.set(false); },
      });
    }

    loadLocations().then((data) => {
      this.locations = data;
      this.countryGroups.set(data.groups);
      this.reconcileLocations();
      this.locationsLoading.set(false);
    }).catch(() => {
      this.error.set('Failed to load countries and cities.');
      this.locationsLoading.set(false);
    });
  }

  save(): void {
    this.error.set(null);
    this.syncCustomValidators();
    this.syncEmployerName();
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    const raw = this.form.getRawValue();
    const selectedCountry = this.locations?.countries.find((c) => c.code === raw.country);
    const payload: any = {
      ...raw,
      country: this.isOtherCountry() ? raw.customCountry.trim() : selectedCountry?.name ?? raw.country,
      city: this.isOtherCity() ? raw.customCity.trim() : raw.city,
      creditScore: raw.creditScore === '' ? null : Number(raw.creditScore),
    };
    delete payload.customCountry;
    delete payload.customCity;
    Object.keys(payload).forEach((k) => { if (payload[k] === '') payload[k] = null; });
    ['firstName','lastName','dateOfBirth','nationalId','addressLine1','city','country','employmentStatus','monthlyIncome','monthlyDebts'].forEach(k => { if (payload[k] === null) payload[k] = ''; });

    this.loading.set(true);
    const req = this.isEdit() ? this.api.update(this.id()!, payload) : this.api.create(payload);
    req.subscribe({
      next: () => { this.loading.set(false); void this.router.navigate(['/customers']); },
      error: (err) => { this.loading.set(false); this.error.set(err?.error?.message ?? 'Save failed.'); },
    });
  }

  private patchCustomer(customer: Customer): void {
    this.form.patchValue({
      ...customer,
      email: customer.email ?? '',
      phone: customer.phone ?? '',
      externalRef: customer.externalRef ?? '',
      addressLine2: customer.addressLine2 ?? '',
      employerName: customer.employerName ?? '',
      creditScore: customer.creditScore?.toString() ?? '',
      notes: customer.notes ?? '',
    }, { emitEvent: false });
    this.reconcileLocations();
    this.syncEmployerName();
  }

  private syncEmployerName(): void {
    if (!this.showEmployerName()) {
      this.form.controls.employerName.setValue('', { emitEvent: false });
    }
  }

  /** Maps saved free-text values back to the dropdowns once both datasets are available. */
  private reconcileLocations(): void {
    if (!this.locations) {
      return;
    }
    const country = this.form.controls.country.value;
    if (country && country !== OTHER_VALUE && !this.locations.countries.some((c) => c.code === country)) {
      const savedCode = this.locations.countryByName.get(country);
      this.form.patchValue(
        savedCode ? { country: savedCode } : { country: OTHER_VALUE, customCountry: country },
        { emitEvent: false },
      );
    }
    this.onCountryChange(this.form.controls.country.value, false);
    const city = this.form.controls.city.value;
    if (city && city !== OTHER_VALUE && !this.cities().includes(city)) {
      this.form.patchValue({ city: OTHER_VALUE, customCity: city }, { emitEvent: false });
    }
    this.syncCustomValidators();
  }

  private onCountryChange(code: string, resetCity = true): void {
    this.cities.set(code !== OTHER_VALUE ? this.locations?.citiesByCountry.get(code) ?? [] : []);
    if (resetCity) {
      this.form.patchValue({ city: '', customCity: '' }, { emitEvent: false });
    }
    this.syncCustomValidators();
    this.syncCurrency();
  }

  private syncCurrency(): void {
    const country = this.form.controls.country.value;
    if (!country) {
      this.currency.set(DEFAULT_CURRENCY);
    } else if (this.isOtherCountry()) {
      this.currency.set(currencyForCountry(this.form.controls.customCountry.value));
    } else {
      this.currency.set(currencyForCountryCode(country));
    }
  }

  private syncCustomValidators(): void {
    const country = this.form.controls.customCountry;
    const city = this.form.controls.customCity;
    if (this.isOtherCountry()) {
      country.setValidators(Validators.required);
    } else {
      country.clearValidators();
      country.setValue('', { emitEvent: false });
    }
    if (this.isOtherCity()) {
      city.setValidators(Validators.required);
    } else {
      city.clearValidators();
      city.setValue('', { emitEvent: false });
    }
    country.updateValueAndValidity({ emitEvent: false });
    city.updateValueAndValidity({ emitEvent: false });
  }
}
