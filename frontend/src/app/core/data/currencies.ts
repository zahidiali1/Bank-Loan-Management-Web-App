import countryAbbreviationRows from 'country-json/src/country-by-abbreviation.json';
import currencyCodeRows from 'country-json/src/country-by-currency-code.json';
import currencyNameRows from 'country-json/src/country-by-currency-name.json';

export const DEFAULT_CURRENCY = 'MAD';

export interface CurrencyOption {
  code: string;
  name: string;
}

interface CurrencyCodeRow {
  country: string;
  currency_code: string;
}

interface CurrencyNameRow {
  country: string;
  currency_name: string;
}

interface CountryAbbreviationRow {
  country: string;
  abbreviation: string;
}

const normalize = (value: string): string => value.trim().toLowerCase();

const currencyNameByCountry = new Map<string, string>();
for (const row of currencyNameRows as CurrencyNameRow[]) {
  if (row.country && row.currency_name) {
    currencyNameByCountry.set(normalize(row.country), row.currency_name.trim());
  }
}

const codeByCountry = new Map<string, string>();
const nameByCode = new Map<string, string>();
for (const row of currencyCodeRows as CurrencyCodeRow[]) {
  const country = normalize(row.country ?? '');
  const code = (row.currency_code ?? '').trim().toUpperCase();
  if (country === '' || code === '') {
    continue;
  }
  codeByCountry.set(country, code);
  if (!nameByCode.has(code)) {
    nameByCode.set(code, currencyNameByCountry.get(country) ?? code);
  }
}

const codeByIso2 = new Map<string, string>();
for (const row of countryAbbreviationRows as CountryAbbreviationRow[]) {
  const iso2 = (row.abbreviation ?? '').trim().toUpperCase();
  const code = codeByCountry.get(normalize(row.country ?? ''));
  if (iso2 !== '' && code) {
    codeByIso2.set(iso2, code);
  }
}

/** World currencies (ISO 4217 codes with readable names), sorted by code. */
export const CURRENCIES: readonly CurrencyOption[] = Array.from(nameByCode.entries())
  .map(([code, name]) => ({ code, name }))
  .sort((a, b) => a.code.localeCompare(b.code));

const knownCodes = new Set(CURRENCIES.map((option) => option.code));

/** Returns the country's currency code, or null when the country is not mapped. */
export function lookupCurrencyForCountry(country: string | null | undefined): string | null {
  if (!country) {
    return null;
  }

  return codeByCountry.get(normalize(country)) ?? null;
}

/** Currency for a country name (e.g. "Morocco" -> "MAD"); falls back to MAD. */
export function currencyForCountry(country: string | null | undefined): string {
  return lookupCurrencyForCountry(country) ?? DEFAULT_CURRENCY;
}

/** Currency for an ISO 3166-1 alpha-2 country code (e.g. "MA" -> "MAD"); falls back to MAD. */
export function currencyForCountryCode(iso2: string | null | undefined): string {
  if (!iso2) {
    return DEFAULT_CURRENCY;
  }

  return codeByIso2.get(iso2.trim().toUpperCase()) ?? DEFAULT_CURRENCY;
}

export function isKnownCurrency(code: string | null | undefined): boolean {
  return !!code && knownCodes.has(code.trim().toUpperCase());
}

export function currencyName(code: string): string {
  return nameByCode.get(code.trim().toUpperCase()) ?? code;
}
