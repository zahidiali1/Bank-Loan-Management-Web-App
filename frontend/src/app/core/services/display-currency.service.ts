import { HttpClient } from '@angular/common/http';
import { Injectable, inject, signal } from '@angular/core';
import { environment } from '../../../environments/environment';
import { DEFAULT_CURRENCY } from '../data/currencies';
import { ExchangeRatesResponse } from '../models/settings.model';

const CURRENCY_STORAGE_KEY = 'blm_display_currency';

@Injectable({ providedIn: 'root' })
export class DisplayCurrencyService {
  private readonly http = inject(HttpClient);

  readonly displayCurrency = signal<string>(this.readStoredCurrency());
  readonly rates = signal<Record<string, number> | null>(null);
  readonly meta = signal<{ base: string; fetchedAt: string; source: string } | null>(null);
  readonly loading = signal(false);
  readonly error = signal<string | null>(null);

  private requested = false;

  loadRates(force = false): void {
    if (this.loading() || (this.requested && !force)) {
      return;
    }
    this.requested = true;
    this.loading.set(true);
    this.error.set(null);
    this.http.get<ExchangeRatesResponse>(`${environment.apiBaseUrl}/exchange-rates`).subscribe({
      next: (response) => {
        this.rates.set(response.rates);
        this.meta.set({ base: response.base, fetchedAt: response.fetchedAt, source: response.source });
        this.loading.set(false);
      },
      error: () => {
        this.error.set('Exchange rates are unavailable right now; amounts are shown in their original currency.');
        this.loading.set(false);
        this.requested = false;
      },
    });
  }

  setDisplayCurrency(code: string | null | undefined): void {
    const normalized = (code ?? DEFAULT_CURRENCY).trim().toUpperCase();
    const next = /^[A-Z]{3}$/.test(normalized) ? normalized : DEFAULT_CURRENCY;
    this.displayCurrency.set(next);
    try {
      localStorage.setItem(CURRENCY_STORAGE_KEY, next);
    } catch {
      // Ignore storage failures.
    }
  }

  /** Converts via USD-based rates; returns null when either currency has no rate. */
  convert(amount: number, from: string, to: string = this.displayCurrency()): number | null {
    const rates = this.rates();
    const fromCode = (from || '').toUpperCase();
    const toCode = (to || '').toUpperCase();
    if (!rates || !Number.isFinite(amount)) {
      return null;
    }
    if (fromCode === toCode) {
      return amount;
    }
    const fromRate = rates[fromCode];
    const toRate = rates[toCode];
    if (!fromRate || !toRate || fromRate <= 0 || toRate <= 0) {
      return null;
    }
    return (amount / fromRate) * toRate;
  }

  convertRounded(amount: number, from: string, to: string = this.displayCurrency()): number | null {
    const converted = this.convert(amount, from, to);
    return converted === null ? null : Math.round(converted * 100) / 100;
  }

  /** Formats an amount in the user's display currency, falling back to the source currency. */
  format(value: string | number | null | undefined, fromCurrency: string | null | undefined): string {
    if (value === null || value === undefined || value === '') {
      return '—';
    }
    const rawText = typeof value === 'number' ? value.toFixed(2) : String(value);
    const from = (fromCurrency ?? '').trim().toUpperCase();
    if (from === '') {
      return rawText;
    }
    const rawNumber = Number(String(value).replace(/,/g, ''));
    if (!Number.isFinite(rawNumber)) {
      return `${rawText} ${from}`;
    }
    const target = this.displayCurrency();
    if (target === from) {
      return `${rawText} ${from}`;
    }
    const converted = this.convert(rawNumber, from, target);
    if (converted === null) {
      return `${rawText} ${from}`;
    }
    const formatted = converted.toLocaleString('en-US', {
      minimumFractionDigits: 2,
      maximumFractionDigits: 2,
    });
    return `${formatted} ${target}`;
  }

  /** Original-currency tooltip shown alongside converted values. */
  original(value: string | number | null | undefined, fromCurrency: string | null | undefined): string {
    if (value === null || value === undefined || value === '') {
      return '';
    }
    const from = (fromCurrency ?? '').trim().toUpperCase();
    return from ? `${value} ${from}` : String(value);
  }

  private readStoredCurrency(): string {
    try {
      const stored = localStorage.getItem(CURRENCY_STORAGE_KEY);
      if (stored && /^[A-Z]{3}$/.test(stored)) {
        return stored;
      }
    } catch {
      // Ignore storage failures.
    }
    return DEFAULT_CURRENCY;
  }
}
