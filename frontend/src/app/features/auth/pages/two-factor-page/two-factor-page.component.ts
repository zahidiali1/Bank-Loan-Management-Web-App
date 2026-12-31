import { Component, computed, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router, RouterLink } from '@angular/router';
import { timer } from 'rxjs';
import { AuthService } from '../../../../core/auth/auth.service';
import { I18nService } from '../../../../core/i18n/i18n.service';
import { TranslatePipe } from '../../../../core/i18n/translate.pipe';
import { formatCountdown } from '../../../../core/utils/countdown';

@Component({
  selector: 'app-two-factor-page',
  imports: [ReactiveFormsModule, RouterLink, TranslatePipe],
  templateUrl: './two-factor-page.component.html',
  styleUrl: './two-factor-page.component.scss',
})
export class TwoFactorPageComponent {
  private readonly fb = inject(FormBuilder);
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);
  private readonly i18n = inject(I18nService);

  readonly loading = signal(false);
  readonly resending = signal(false);
  readonly error = signal<string | null>(null);
  readonly info = signal<string | null>(null);
  readonly now = signal(Date.now());
  readonly hasPendingToken = computed(() => this.auth.pendingTwoFactorToken() !== null);
  readonly maskedEmail = computed(
    () => this.auth.pendingTwoFactorMeta()?.maskedEmail ?? this.i18n.t('your email'),
  );
  readonly expiresInSeconds = computed(() => {
    const expiresAt = this.auth.pendingTwoFactorMeta()?.expiresAt ?? 0;
    return Math.max(0, Math.ceil((expiresAt - this.now()) / 1000));
  });
  readonly resendWaitSeconds = computed(() => {
    const resendAt = this.auth.pendingTwoFactorMeta()?.resendAvailableAt ?? 0;
    return Math.max(0, Math.ceil((resendAt - this.now()) / 1000));
  });
  readonly expired = computed(() => this.hasPendingToken() && this.expiresInSeconds() <= 0);
  readonly formatCountdown = formatCountdown;

  readonly form = this.fb.nonNullable.group({
    code: ['', [Validators.required, Validators.pattern(/^\d{6}$/)]],
  });

  constructor() {
    timer(0, 1000)
      .pipe(takeUntilDestroyed())
      .subscribe(() => this.now.set(Date.now()));
  }

  submit(): void {
    this.error.set(null);
    this.info.set(null);
    if (this.expired()) {
      this.error.set('Your code has expired. Request a new code to continue.');
      return;
    }
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.loading.set(true);
    this.auth.verifyTwoFactor(this.form.controls.code.value).subscribe({
      next: () => {
        this.loading.set(false);
        void this.router.navigate(['/dashboard']);
      },
      error: (err) => {
        this.loading.set(false);
        const message = err?.error?.message ?? err?.message ?? 'Invalid two-factor code.';
        if (err?.status === 401 && String(message).toLowerCase().includes('token')) {
          this.auth.cancelTwoFactor();
          this.error.set(String(message));
          return;
        }
        this.error.set(String(message));
      },
    });
  }

  resend(): void {
    if (this.resending() || this.loading() || this.resendWaitSeconds() > 0) {
      return;
    }
    this.error.set(null);
    this.info.set(null);
    this.resending.set(true);
    this.auth.resendTwoFactor().subscribe({
      next: () => {
        this.resending.set(false);
        this.form.controls.code.reset('');
        this.now.set(Date.now());
        this.info.set('A new code has been sent.');
      },
      error: (err) => {
        this.resending.set(false);
        if (err?.status === 429 && Number(err?.error?.retryAfterSeconds) > 0) {
          this.auth.deferTwoFactorResend(Number(err.error.retryAfterSeconds));
        }
        if (err?.status === 401) {
          this.auth.cancelTwoFactor();
          this.error.set(String(err?.error?.message ?? 'Invalid or expired two-factor token.'));
          return;
        }
        this.error.set(String(err?.error?.message ?? 'Could not resend the code. Please try again.'));
      },
    });
  }

  cancel(): void {
    this.auth.cancelTwoFactor();
  }
}
