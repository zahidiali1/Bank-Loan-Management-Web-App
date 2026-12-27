import { DOCUMENT } from '@angular/common';
import { Injectable, computed, effect, inject, signal } from '@angular/core';
import { LANGUAGES } from './languages';
import { TRANSLATIONS } from './translations';

const LANGUAGE_STORAGE_KEY = 'blm_language';

/** Languages written right-to-left; used to mirror the layout. */
export const RTL_LANGUAGE_CODES: ReadonlySet<string> = new Set([
  'ar', 'ary', 'arc', 'azb', 'ckb', 'dv', 'fa', 'he', 'ks', 'ku', 'mzn', 'nqo', 'ps', 'sd', 'syr', 'ug', 'ur', 'yi',
]);

/** Languages translated in the interface, in the order shown to users. */
export const UI_LANGUAGES: readonly { code: string; nativeName: string }[] = [
  { code: 'en', nativeName: 'English' },
  { code: 'fr', nativeName: 'Français' },
  { code: 'ar', nativeName: 'العربية' },
  { code: 'ary', nativeName: 'الدارجة المغربية' },
  { code: 'es', nativeName: 'Español' },
  { code: 'it', nativeName: 'Italiano' },
  { code: 'tr', nativeName: 'Türkçe' },
  { code: 'ru', nativeName: 'Русский' },
  { code: 'nl', nativeName: 'Nederlands' },
  { code: 'de', nativeName: 'Deutsch' },
  { code: 'sv', nativeName: 'Svenska' },
  { code: 'no', nativeName: 'Norsk' },
  { code: 'pt', nativeName: 'Português' },
];

const UI_LANGUAGE_NATIVE = new Map(UI_LANGUAGES.map((item) => [item.code, item.nativeName]));
const KNOWN_CODES = new Set(LANGUAGES.map((item) => item.code));
const TRANSLATED_CODES = new Set([...Object.keys(TRANSLATIONS), 'en']);

@Injectable({ providedIn: 'root' })
export class I18nService {
  private readonly document = inject(DOCUMENT);

  readonly language = signal<string>(this.readStoredLanguage());
  readonly isRtl = computed(() => RTL_LANGUAGE_CODES.has(this.language()));
  readonly translatedCodes: ReadonlySet<string> = TRANSLATED_CODES;
  private readonly displayNames = new Map<string, Intl.DisplayNames | null>();

  constructor() {
    effect(() => {
      const lang = this.language();
      const root = this.document.documentElement;
      root.lang = lang;
      root.dir = RTL_LANGUAGE_CODES.has(lang) ? 'rtl' : 'ltr';
    });
  }

  setLanguage(code: string | null | undefined): void {
    const normalized = (code ?? 'en').trim();
    const next = KNOWN_CODES.has(normalized) ? normalized : 'en';
    this.language.set(next);
    try {
      localStorage.setItem(LANGUAGE_STORAGE_KEY, next);
    } catch {
      // Ignore storage failures (private mode).
    }
  }

  isTranslated(code: string): boolean {
    return TRANSLATED_CODES.has(code);
  }

  nativeName(code: string): string {
    return UI_LANGUAGE_NATIVE.get(code) ?? code;
  }

  /** Localized display name for a language code, falling back to its English name. */
  languageName(code: string, englishName: string): string {
    try {
      const lang = this.language();
      let names = this.displayNames.get(lang);
      if (names === undefined) {
        try {
          names = new Intl.DisplayNames([lang], { type: 'language' });
        } catch {
          names = null;
        }
        this.displayNames.set(lang, names);
      }
      const localized = names?.of(code);
      if (localized && localized.toLowerCase() !== code.toLowerCase()) {
        return localized;
      }
    } catch {
      // Intl.DisplayNames unavailable for this locale.
    }
    return englishName;
  }

  /** Translates an English phrase; falls back to the phrase itself. */
  t(key: string, params?: Record<string, string | number>): string {
    const lang = this.language();
    const dict = TRANSLATIONS[lang] ?? (lang === 'nb' ? TRANSLATIONS['no'] : undefined);
    let text = dict?.[key];
    if (text === undefined || text === '') {
      text = key;
    }
    if (params) {
      for (const [name, value] of Object.entries(params)) {
        text = text.split(`{${name}}`).join(String(value));
      }
    }
    return text;
  }

  private readStoredLanguage(): string {
    try {
      const stored = localStorage.getItem(LANGUAGE_STORAGE_KEY);
      if (stored && KNOWN_CODES.has(stored)) {
        return stored;
      }
    } catch {
      // Ignore storage failures.
    }
    return 'en';
  }
}
