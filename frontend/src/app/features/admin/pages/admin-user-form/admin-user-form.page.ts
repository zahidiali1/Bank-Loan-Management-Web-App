import { DatePipe } from '@angular/common';
import { Component, inject, signal } from '@angular/core';
import {
  AbstractControl,
  FormBuilder,
  ReactiveFormsModule,
  ValidationErrors,
  ValidatorFn,
  Validators,
} from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { AdminUsersService } from '../../../../core/api/admin-users.service';
import { AuthService } from '../../../../core/auth/auth.service';
import { TranslatePipe } from '../../../../core/i18n/translate.pipe';
import { AdminUser } from '../../../../core/models/admin-user.model';
import { ALL_ROLES, ROLE_LABELS, UserRole } from '../../../../core/models/role';
import { apiErrorMessage, apiFieldErrors } from '../../../../core/utils/api-error';

const passwordLengthValidator: ValidatorFn = (control: AbstractControl): ValidationErrors | null => {
  const value = control.value;
  if (typeof value !== 'string' || value === '') {
    return null;
  }
  return value.length < 8 ? { minlength: { requiredLength: 8 } } : null;
};

@Component({
  selector: 'app-admin-user-form-page',
  imports: [DatePipe, ReactiveFormsModule, RouterLink, TranslatePipe],
  templateUrl: './admin-user-form.page.html',
  styleUrl: './admin-user-form.page.scss',
})
export class AdminUserFormPage {
  private readonly fb = inject(FormBuilder);
  private readonly api = inject(AdminUsersService);
  private readonly auth = inject(AuthService);
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);

  readonly id = signal<string | null>(this.route.snapshot.paramMap.get('id'));
  readonly isEdit = () => this.id() !== null;
  readonly selfAccount = signal(false);

  readonly loading = signal(false);
  readonly saving = signal(false);
  readonly loadError = signal<string | null>(null);
  readonly formError = signal<string | null>(null);
  readonly serverErrors = signal<Record<string, string>>({});
  readonly loadedUser = signal<AdminUser | null>(null);

  readonly roles = ALL_ROLES;
  readonly roleLabels = ROLE_LABELS;

  readonly form = this.fb.nonNullable.group({
    email: ['', [Validators.required, Validators.email, Validators.maxLength(180)]],
    firstName: ['', [Validators.required, Validators.maxLength(100)]],
    lastName: ['', [Validators.required, Validators.maxLength(100)]],
    phone: ['', [Validators.maxLength(40)]],
    role: [UserRole.LoanOfficer, [Validators.required]],
    password: ['', [passwordLengthValidator]],
  });

  constructor() {
    if (!this.isEdit()) {
      this.form.controls.password.addValidators(Validators.required);
      this.form.controls.password.updateValueAndValidity();
    }

    this.form.valueChanges.subscribe(() => {
      if (Object.keys(this.serverErrors()).length > 0) {
        this.serverErrors.set({});
      }
      if (this.formError()) {
        this.formError.set(null);
      }
    });

    const id = this.id();
    if (id) {
      this.loading.set(true);
      this.api.get(id).subscribe({
        next: ({ user }) => {
          this.loadedUser.set(user);
          this.form.patchValue({
            email: user.email,
            firstName: user.firstName,
            lastName: user.lastName,
            phone: user.phone ?? '',
            role: user.role,
          });
          if (this.auth.currentUser()?.id === user.id) {
            this.selfAccount.set(true);
            this.form.controls.role.disable({ emitEvent: false });
          }
          this.loading.set(false);
        },
        error: (err) => {
          this.loadError.set(apiErrorMessage(err, 'Failed to load user.'));
          this.loading.set(false);
        },
      });
    }
  }

  fieldError(field: 'email' | 'firstName' | 'lastName' | 'phone' | 'role' | 'password'): string | null {
    const server = this.serverErrors()[field];
    if (server) {
      return server;
    }
    const control = this.form.controls[field];
    if (!control.touched && !this.saving()) {
      return null;
    }
    if (control.hasError('required')) {
      switch (field) {
        case 'email':
          return 'Email is required.';
        case 'firstName':
          return 'First name is required.';
        case 'lastName':
          return 'Last name is required.';
        case 'role':
          return 'Role is required.';
        case 'password':
          return 'Password is required.';
        default:
          return 'This field is required.';
      }
    }
    if (control.hasError('email')) {
      return 'Email is invalid.';
    }
    if (control.hasError('maxlength')) {
      const requiredLength = (control.getError('maxlength') as { requiredLength?: number } | null)?.requiredLength;
      if (field === 'email' || requiredLength === 180) {
        return 'Email must be at most 180 characters.';
      }
      if (field === 'firstName' || requiredLength === 100) {
        return 'First name must be at most 100 characters.';
      }
      if (field === 'lastName') {
        return 'Last name must be at most 100 characters.';
      }
      if (field === 'phone' || requiredLength === 40) {
        return 'Phone must be at most 40 characters.';
      }
    }
    if (field === 'password' && control.hasError('minlength')) {
      return 'Password must be at least 8 characters.';
    }
    return null;
  }

  save(): void {
    this.formError.set(null);
    this.serverErrors.set({});
    this.form.markAllAsTouched();

    if (this.form.invalid) {
      return;
    }

    const raw = this.form.getRawValue();
    const payload: {
      email: string;
      firstName: string;
      lastName: string;
      phone: string | null;
      role: UserRole;
      password?: string;
    } = {
      email: raw.email.trim(),
      firstName: raw.firstName.trim(),
      lastName: raw.lastName.trim(),
      phone: raw.phone.trim() === '' ? null : raw.phone.trim(),
      role: raw.role,
    };

    if (raw.password !== '') {
      payload.password = raw.password;
    }

    this.saving.set(true);
    const id = this.id();
    const request$ = id ? this.api.update(id, payload) : this.api.create(payload);

    request$.subscribe({
      next: () => {
        this.saving.set(false);
        void this.router.navigate(['/admin/users']);
      },
      error: (err) => {
        this.saving.set(false);
        const fields = apiFieldErrors(err);
        this.serverErrors.set(fields);
        this.formError.set(apiErrorMessage(err, 'Save failed.'));
      },
    });
  }
}
