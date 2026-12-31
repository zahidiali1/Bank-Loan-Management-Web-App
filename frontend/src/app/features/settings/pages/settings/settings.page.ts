import { DatePipe, NgClass } from '@angular/common';
import { Component, DestroyRef, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { AccountService } from '../../../../core/api/account.service';
import { AuthService } from '../../../../core/auth/auth.service';
import { CURRENCIES, CurrencyOption, DEFAULT_CURRENCY } from '../../../../core/data/currencies';
import { I18nService, UI_LANGUAGES } from '../../../../core/i18n/i18n.service';
import { LANGUAGES } from '../../../../core/i18n/languages';
import { TranslatePipe } from '../../../../core/i18n/translate.pipe';
import {
  NOTIFICATION_CHANNELS,
  NotificationChannel,
  NotificationChannelOption,
} from '../../../../core/models/settings.model';
import { DisplayCurrencyService } from '../../../../core/services/display-currency.service';
import { formatCountdown } from '../../../../core/utils/countdown';

interface LanguageRow {
  code: string;
  englishName: string;
  label: string;
  translated: boolean;
  search: string;
}

type PermissionState = NotificationPermission | 'unsupported';
type TwoFactorAction = 'enable' | 'disable';
type TwoFactorStep = 'idle' | 'password' | 'code';

const AVATAR_TYPES = ['image/jpeg', 'image/png', 'image/webp'];
const AVATAR_MAX_BYTES = 2 * 1024 * 1024;

@Component({
  selector: 'app-settings-page',
  imports: [DatePipe, FormsModule, NgClass, TranslatePipe],
  templateUrl: './settings.page.html',
  styleUrl: './settings.page.scss',
})
export class SettingsPage {
  private readonly account = inject(AccountService);
  private readonly auth = inject(AuthService);
  private readonly i18n = inject(I18nService);
  private readonly currency = inject(DisplayCurrencyService);
  private readonly destroyRef = inject(DestroyRef);

  readonly user = this.auth.currentUser;
  readonly uiLanguages = UI_LANGUAGES;
  readonly channels: readonly NotificationChannelOption[] = NOTIFICATION_CHANNELS;
  readonly currencyOptions: readonly CurrencyOption[] = CURRENCIES;
  readonly ratesMeta = this.currency.meta;
  readonly ratesLoading = this.currency.loading;
  readonly ratesError = this.currency.error;

  readonly language = signal(this.user()?.language ?? 'en');
  readonly languageQuery = signal('');
  readonly displayCurrency = signal(this.user()?.displayCurrency ?? DEFAULT_CURRENCY);
  readonly notificationChannel = signal<NotificationChannel>(this.user()?.notificationChannel ?? 'IN_APP');

  readonly savingPreferences = signal(false);
  readonly preferencesError = signal<string | null>(null);
  readonly preferencesSuccess = signal<string | null>(null);

  readonly uploadingAvatar = signal(false);
  readonly avatarError = signal<string | null>(null);
  readonly avatarSuccess = signal<string | null>(null);

  readonly twoFactorEnabled = computed(() => this.user()?.twoFactorEnabled === true);
  readonly twoFactorStep = signal<TwoFactorStep>('idle');
  readonly twoFactorAction = signal<TwoFactorAction | null>(null);
  readonly twoFactorPassword = signal('');
  readonly twoFactorCode = signal('');
  readonly twoFactorLoading = signal(false);
  readonly twoFactorResending = signal(false);
  readonly twoFactorError = signal<string | null>(null);
  readonly twoFactorSuccess = signal<string | null>(null);
  readonly twoFactorInfo = signal<string | null>(null);
  readonly twoFactorExpiresAt = signal<number | null>(null);
  readonly twoFactorResendAt = signal<number | null>(null);
  readonly now = signal(Date.now());
  readonly twoFactorBusy = computed(() => this.twoFactorLoading() || this.twoFactorResending());
  readonly twoFactorCodeExpirySeconds = computed(() =>
    Math.max(0, Math.ceil(((this.twoFactorExpiresAt() ?? 0) - this.now()) / 1000)),
  );
  readonly twoFactorResendWaitSeconds = computed(() =>
    Math.max(0, Math.ceil(((this.twoFactorResendAt() ?? 0) - this.now()) / 1000)),
  );
  readonly twoFactorCodeExpired = computed(
    () => this.twoFactorStep() === 'code' && this.twoFactorCodeExpirySeconds() <= 0,
  );
  readonly formatCountdown = formatCountdown;

  private twoFactorPasswordSecret: string | null = null;
  private twoFactorTicker: ReturnType<typeof setInterval> | null = null;

  readonly notificationSupported = typeof Notification !== 'undefined';
  readonly notificationPermission = signal<PermissionState>(this.readPermission());

  constructor() {
    this.destroyRef.onDestroy(() => {
      this.clearTwoFactorSecret();
      this.stopTwoFactorTicker();
    });
  }

  readonly languageRows = computed<LanguageRow[]>(() => {
    const query = this.languageQuery().trim().toLowerCase();
    const rows: LanguageRow[] = LANGUAGES.map((option) => {
      const localized = this.i18n.languageName(option.code, option.name);
      const native = this.i18n.nativeName(option.code);
      const translated = this.i18n.isTranslated(option.code);
      let label = localized;
      if (translated && native && native.toLowerCase() !== localized.toLowerCase()) {
        label = `${localized} — ${native}`;
      }
      const displayLabel = translated ? `★ ${label}` : label;
      const search = `${option.code} ${option.name} ${localized} ${native}`.toLowerCase();
      return { code: option.code, englishName: option.name, label: displayLabel, translated, search };
    }).sort((a, b) => a.label.localeCompare(b.label, this.i18n.language()));
    if (query === '') {
      return rows;
    }
    const filtered = rows.filter((row) => row.search.includes(query));
    const selected = rows.find((row) => row.code === this.language());
    if (selected && !filtered.some((row) => row.code === selected.code)) {
      filtered.unshift(selected);
    }
    return filtered;
  });

  readonly selectedLanguageLabel = computed(() => {
    const code = this.language();
    const option = LANGUAGES.find((item) => item.code === code);
    if (!option) {
      return code;
    }
    const localized = this.i18n.languageName(option.code, option.name);
    const native = this.i18n.nativeName(option.code);
    return native !== localized ? `${localized} — ${native}` : localized;
  });

  readonly selectedLanguageTranslated = computed(() => this.i18n.isTranslated(this.language()));

  readonly userInitials = computed(() => {
    const user = this.user();
    if (!user) return '?';
    const initials = `${user.firstName?.[0] ?? ''}${user.lastName?.[0] ?? ''}`.trim();
    return (initials || user.email.slice(0, 2)).toUpperCase();
  });

  readonly translatedLanguages = computed(() => UI_LANGUAGES);

  selectLanguage(code: string): void {
    this.language.set(code);
  }

  savePreferences(): void {
    if (this.savingPreferences()) {
      return;
    }
    this.savingPreferences.set(true);
    this.preferencesError.set(null);
    this.preferencesSuccess.set(null);
    this.account
      .updateSettings({
        language: this.language(),
        displayCurrency: this.displayCurrency(),
        notificationChannel: this.notificationChannel(),
      })
      .subscribe({
        next: (response) => {
          this.savingPreferences.set(false);
          this.auth.currentUser.set(response.user);
          this.i18n.setLanguage(response.user.language);
          this.currency.setDisplayCurrency(response.user.displayCurrency);
          this.preferencesSuccess.set(this.i18n.t('Settings saved.'));
          if (response.user.notificationChannel !== 'EMAIL') {
            this.requestBrowserPermission();
          }
        },
        error: (err) => {
          this.savingPreferences.set(false);
          this.preferencesError.set(this.errorMessage(err, this.i18n.t('Could not save settings.')));
        },
      });
  }

  requestBrowserPermission(): void {
    if (typeof Notification === 'undefined') {
      this.notificationPermission.set('unsupported');
      return;
    }
    if (Notification.permission !== 'default') {
      this.notificationPermission.set(Notification.permission);
      return;
    }
    Notification.requestPermission()
      .then((permission) => this.notificationPermission.set(permission))
      .catch(() => this.notificationPermission.set(Notification.permission));
  }

  sendTestNotification(): void {
    if (typeof Notification === 'undefined') {
      return;
    }
    const show = () => {
      new Notification('Bank & Loan Management', {
        body: this.i18n.t('Desktop notifications are working.'),
      });
    };
    if (Notification.permission === 'granted') {
      show();
      return;
    }
    Notification.requestPermission()
      .then((permission) => {
        this.notificationPermission.set(permission);
        if (permission === 'granted') {
          show();
        }
      })
      .catch(() => this.notificationPermission.set(Notification.permission));
  }

  onAvatarSelected(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    input.value = '';
    if (!file) {
      return;
    }
    this.avatarError.set(null);
    this.avatarSuccess.set(null);
    if (!AVATAR_TYPES.includes(file.type)) {
      this.avatarError.set(this.i18n.t('Profile picture must be a JPEG, PNG or WebP image.'));
      return;
    }
    if (file.size > AVATAR_MAX_BYTES) {
      this.avatarError.set(this.i18n.t('Profile picture must be 2 MB or smaller.'));
      return;
    }
    this.uploadingAvatar.set(true);
    this.account.uploadAvatar(file).subscribe({
      next: (response) => {
        this.uploadingAvatar.set(false);
        this.auth.currentUser.set(response.user);
        this.avatarSuccess.set(this.i18n.t('Profile picture updated.'));
      },
      error: (err) => {
        this.uploadingAvatar.set(false);
        this.avatarError.set(this.errorMessage(err, this.i18n.t('Failed to upload profile picture.')));
      },
    });
  }

  removeAvatar(): void {
    if (!this.user()?.profilePictureUrl) {
      return;
    }
    if (!confirm(this.i18n.t('Remove your profile picture?'))) {
      return;
    }
    this.avatarError.set(null);
    this.avatarSuccess.set(null);
    this.uploadingAvatar.set(true);
    this.account.removeAvatar().subscribe({
      next: (response) => {
        this.uploadingAvatar.set(false);
        this.auth.currentUser.set(response.user);
        this.avatarSuccess.set(this.i18n.t('Profile picture removed.'));
      },
      error: (err) => {
        this.uploadingAvatar.set(false);
        this.avatarError.set(this.errorMessage(err, this.i18n.t('Failed to remove profile picture.')));
      },
    });
  }

  startTwoFactor(action: TwoFactorAction): void {
    this.resetTwoFactorFlow();
    this.twoFactorError.set(null);
    this.twoFactorSuccess.set(null);
    this.twoFactorAction.set(action);
    this.twoFactorStep.set('password');
  }

  cancelTwoFactor(): void {
    this.resetTwoFactorFlow();
    this.twoFactorError.set(null);
  }

  sendTwoFactorPassword(): void {
    if (this.twoFactorBusy()) {
      return;
    }
    const action = this.twoFactorAction();
    if (action !== 'enable' && action !== 'disable') {
      return;
    }
    const password = this.twoFactorPassword();
    if (password.length === 0) {
      this.twoFactorError.set('Current password is required.');
      return;
    }

    this.twoFactorError.set(null);
    this.twoFactorInfo.set(null);
    this.twoFactorLoading.set(true);
    const request$ = action === 'enable'
      ? this.account.requestEnableTwoFactor(password)
      : this.account.requestDisableTwoFactor(password);
    request$.subscribe({
      next: (response) => {
        this.twoFactorLoading.set(false);
        this.twoFactorPasswordSecret = password;
        this.twoFactorPassword.set('');
        this.twoFactorCode.set('');
        this.twoFactorStep.set('code');
        this.applyTwoFactorDeliveryMeta(response);
        this.startTwoFactorTicker();
      },
      error: (err) => {
        this.twoFactorLoading.set(false);
        this.twoFactorError.set(
          this.errorMessage(err, this.i18n.t('Could not send verification code. Please try again.')),
        );
      },
    });
  }

  confirmTwoFactor(): void {
    if (this.twoFactorBusy()) {
      return;
    }
    const action = this.twoFactorAction();
    if (action !== 'enable' && action !== 'disable') {
      return;
    }
    const code = this.twoFactorCode().trim();
    if (!/^\d{6}$/.test(code)) {
      this.twoFactorError.set('Enter a 6-digit code.');
      return;
    }
    if (this.twoFactorCodeExpired()) {
      this.twoFactorError.set('Your code has expired. Request a new code to continue.');
      return;
    }

    this.twoFactorError.set(null);
    this.twoFactorInfo.set(null);
    this.twoFactorLoading.set(true);
    const request$ = action === 'enable'
      ? this.account.confirmEnableTwoFactor(code)
      : this.account.confirmDisableTwoFactor(code);
    request$.subscribe({
      next: (response) => {
        this.auth.currentUser.set(response.user);
        this.resetTwoFactorFlow();
        this.twoFactorSuccess.set(
          action === 'enable'
            ? 'Two-factor authentication enabled.'
            : 'Two-factor authentication disabled.',
        );
      },
      error: (err) => {
        this.twoFactorLoading.set(false);
        this.twoFactorError.set(
          this.errorMessage(err, this.i18n.t('Could not update two-factor authentication. Please try again.')),
        );
      },
    });
  }

  resendTwoFactorCode(): void {
    if (this.twoFactorBusy() || this.twoFactorResendWaitSeconds() > 0) {
      return;
    }
    const action = this.twoFactorAction();
    const password = this.twoFactorPasswordSecret;
    if ((action !== 'enable' && action !== 'disable') || password === null) {
      this.twoFactorError.set('Current password is required.');
      return;
    }

    this.twoFactorError.set(null);
    this.twoFactorInfo.set(null);
    this.twoFactorResending.set(true);
    const request$ = action === 'enable'
      ? this.account.requestEnableTwoFactor(password)
      : this.account.requestDisableTwoFactor(password);
    request$.subscribe({
      next: (response) => {
        this.twoFactorResending.set(false);
        this.twoFactorCode.set('');
        this.applyTwoFactorDeliveryMeta(response);
        this.twoFactorInfo.set('A new code has been sent.');
      },
      error: (err) => {
        this.twoFactorResending.set(false);
        if (err?.status === 429 && Number(err?.error?.retryAfterSeconds) > 0) {
          const now = Date.now();
          this.now.set(now);
          this.twoFactorResendAt.set(now + Number(err.error.retryAfterSeconds) * 1000);
        }
        this.twoFactorError.set(
          this.errorMessage(err, this.i18n.t('Could not resend the code. Please try again.')),
        );
      },
    });
  }

  private resetTwoFactorFlow(): void {
    this.stopTwoFactorTicker();
    this.clearTwoFactorSecret();
    this.twoFactorStep.set('idle');
    this.twoFactorAction.set(null);
    this.twoFactorPassword.set('');
    this.twoFactorCode.set('');
    this.twoFactorLoading.set(false);
    this.twoFactorResending.set(false);
    this.twoFactorInfo.set(null);
    this.twoFactorExpiresAt.set(null);
    this.twoFactorResendAt.set(null);
  }

  private applyTwoFactorDeliveryMeta(response: { expiresInSeconds: number; resendAfterSeconds: number }): void {
    const now = Date.now();
    this.now.set(now);
    this.twoFactorExpiresAt.set(now + response.expiresInSeconds * 1000);
    this.twoFactorResendAt.set(now + response.resendAfterSeconds * 1000);
  }

  private startTwoFactorTicker(): void {
    this.stopTwoFactorTicker();
    this.now.set(Date.now());
    this.twoFactorTicker = setInterval(() => this.now.set(Date.now()), 1000);
  }

  private stopTwoFactorTicker(): void {
    if (this.twoFactorTicker !== null) {
      clearInterval(this.twoFactorTicker);
      this.twoFactorTicker = null;
    }
  }

  private clearTwoFactorSecret(): void {
    this.twoFactorPasswordSecret = null;
  }

  channelTitle(channel: NotificationChannel): string {
    switch (channel) {
      case 'IN_APP':
        return 'In-app & desktop';
      case 'EMAIL':
        return 'Email';
      default:
        return 'Both';
    }
  }

  channelDescription(channel: NotificationChannel): string {
    switch (channel) {
      case 'IN_APP':
        return 'Show notifications inside the app and as browser desktop notifications.';
      case 'EMAIL':
        return 'Send notifications to your account email address.';
      default:
        return 'Use both desktop notifications and email.';
    }
  }

  permissionLabel(): string {
    const state = this.notificationPermission();
    if (state === 'unsupported') return 'This browser does not support desktop notifications.';
    if (state === 'granted') return 'Desktop notifications are allowed in this browser.';
    if (state === 'denied') return 'Desktop notifications are blocked in your browser settings.';
    return 'Desktop notifications are not enabled yet.';
  }

  private readPermission(): PermissionState {
    if (typeof Notification === 'undefined') {
      return 'unsupported';
    }
    return Notification.permission;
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
