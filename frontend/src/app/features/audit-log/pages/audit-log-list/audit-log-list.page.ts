import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { AuditLogService } from '../../../../core/api/audit-log.service';
import { I18nService } from '../../../../core/i18n/i18n.service';
import { TranslatePipe } from '../../../../core/i18n/translate.pipe';
import {
  AuditLogEntry,
  AuditLogFilterOptions,
  AuditLogFilters,
  auditActionIcon,
  auditActionLabel,
  auditActionTone,
  auditEntityLabel,
  auditEntityRoute,
  auditFieldLabel,
} from '../../../../core/models/audit-log.model';
import { ROLE_LABELS, UserRole } from '../../../../core/models/role';

interface AuditFieldChange {
  key: string;
  label: string;
  before: string;
  after: string;
  changed: boolean;
}

interface AuditRowView {
  entry: AuditLogEntry;
  actionLabel: string;
  actionIcon: string;
  actionTone: string;
  entityLabel: string;
  entityLink: string[] | null;
  shortEntityId: string | null;
  actorName: string;
  actorEmail: string | null;
  actorRole: string | null;
  timestamp: string;
  fields: AuditFieldChange[];
}

@Component({
  selector: 'app-audit-log-list-page',
  imports: [FormsModule, RouterLink, TranslatePipe],
  templateUrl: './audit-log-list.page.html',
  styleUrl: './audit-log-list.page.scss',
})
export class AuditLogListPage {
  private readonly api = inject(AuditLogService);
  private readonly i18n = inject(I18nService);

  readonly items = signal<AuditLogEntry[]>([]);
  readonly filterOptions = signal<AuditLogFilterOptions>({ actions: [], entityTypes: [] });
  readonly total = signal(0);
  readonly page = signal(1);
  readonly pages = signal(1);
  readonly loading = signal(false);
  readonly error = signal<string | null>(null);
  readonly expandedId = signal<string | null>(null);

  readonly q = signal('');
  readonly action = signal('');
  readonly entityType = signal('');
  readonly from = signal('');
  readonly to = signal('');
  private readonly applied = signal<AuditLogFilters>({});

  readonly actionLabel = auditActionLabel;
  readonly entityLabel = auditEntityLabel;

  readonly hasFilters = computed(() => {
    const filters = this.applied();
    return Boolean(filters.q || filters.action || filters.entityType || filters.from || filters.to);
  });

  readonly rows = computed<AuditRowView[]>(() => {
    const lang = this.i18n.language();
    return this.items().map((entry) => this.toRow(entry, lang));
  });

  private readonly pageSize = 20;
  private readonly dateTimeFormatters = new Map<string, Intl.DateTimeFormat>();
  private readonly dateFormatters = new Map<string, Intl.DateTimeFormat>();

  constructor() {
    this.load();
  }

  applyFilters(): void {
    const q = this.q().trim();
    this.applied.set({
      q: q === '' ? undefined : q,
      action: this.action() || undefined,
      entityType: this.entityType() || undefined,
      from: this.from() || undefined,
      to: this.to() || undefined,
    });
    this.page.set(1);
    this.expandedId.set(null);
    this.load();
  }

  resetFilters(): void {
    this.q.set('');
    this.action.set('');
    this.entityType.set('');
    this.from.set('');
    this.to.set('');
    this.applied.set({});
    this.page.set(1);
    this.expandedId.set(null);
    this.load();
  }

  load(): void {
    this.loading.set(true);
    this.error.set(null);
    this.api.list({ ...this.applied(), page: this.page(), limit: this.pageSize }).subscribe({
      next: (res) => {
        this.items.set(res.items);
        this.filterOptions.set(res.filterOptions);
        this.total.set(res.pagination.total);
        this.page.set(res.pagination.page);
        this.pages.set(Math.max(1, res.pagination.pages));
        this.loading.set(false);
        this.expandedId.set(null);
      },
      error: (err) => {
        this.error.set(err?.error?.message ?? 'Failed to load audit log.');
        this.loading.set(false);
      },
    });
  }

  goToPage(next: number): void {
    if (next < 1 || next > this.pages() || next === this.page()) {
      return;
    }
    this.page.set(next);
    this.expandedId.set(null);
    this.load();
  }

  toggle(id: string): void {
    this.expandedId.update((current) => (current === id ? null : id));
  }

  private toRow(entry: AuditLogEntry, lang: string): AuditRowView {
    const role = entry.actor ? (entry.actor.role as UserRole) : null;
    return {
      entry,
      actionLabel: auditActionLabel(entry.action),
      actionIcon: auditActionIcon(entry.action),
      actionTone: auditActionTone(entry.action),
      entityLabel: auditEntityLabel(entry.entityType),
      entityLink: auditEntityRoute(entry),
      shortEntityId: entry.entityId ? entry.entityId.slice(0, 8) : null,
      actorName: entry.actor?.fullName || this.i18n.t('System'),
      actorEmail: entry.actor?.email ?? null,
      actorRole: role ? (ROLE_LABELS[role] ?? entry.actor?.role ?? null) : null,
      timestamp: this.formatDateTime(entry.createdAt, lang),
      fields: this.buildFields(entry, lang),
    };
  }

  private buildFields(entry: AuditLogEntry, lang: string): AuditFieldChange[] {
    const oldValues = entry.oldValues;
    const newValues = entry.newValues;
    const keys: string[] = [];
    const addKey = (key: string): void => {
      if (!keys.includes(key)) {
        keys.push(key);
      }
    };
    if (oldValues) {
      Object.keys(oldValues).forEach(addKey);
    }
    if (newValues) {
      Object.keys(newValues).forEach(addKey);
    }
    return keys.map((key) => {
      const before = this.formatValue(oldValues?.[key], lang);
      const after = this.formatValue(newValues?.[key], lang);
      return {
        key,
        label: auditFieldLabel(key),
        before,
        after,
        changed: before !== after,
      };
    });
  }

  private formatValue(value: unknown, lang: string): string {
    if (value === null || value === undefined || value === '') {
      return '—';
    }
    if (typeof value === 'boolean') {
      return value ? this.i18n.t('Yes') : this.i18n.t('No');
    }
    if (typeof value === 'string') {
      if (value === '[REDACTED]') {
        return this.i18n.t('Redacted');
      }
      if (/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/.test(value)) {
        return this.formatDateTime(value, lang);
      }
      if (/^\d{4}-\d{2}-\d{2}$/.test(value)) {
        return this.formatDateOnly(value, lang);
      }
      return value;
    }
    if (typeof value === 'number' || typeof value === 'bigint') {
      return String(value);
    }
    try {
      return JSON.stringify(value) ?? String(value);
    } catch {
      return String(value);
    }
  }

  private formatDateTime(iso: string, lang: string): string {
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) {
      return iso;
    }
    let formatter = this.dateTimeFormatters.get(lang);
    if (!formatter) {
      formatter = this.createFormatter(lang, {
        year: 'numeric',
        month: 'short',
        day: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
      });
      this.dateTimeFormatters.set(lang, formatter);
    }
    return formatter.format(date);
  }

  private formatDateOnly(value: string, lang: string): string {
    const date = new Date(`${value}T00:00:00Z`);
    if (Number.isNaN(date.getTime())) {
      return value;
    }
    const cacheKey = `${lang}-date`;
    let formatter = this.dateFormatters.get(cacheKey);
    if (!formatter) {
      formatter = this.createFormatter(lang, { year: 'numeric', month: 'short', day: 'numeric', timeZone: 'UTC' });
      this.dateFormatters.set(cacheKey, formatter);
    }
    return formatter.format(date);
  }

  private createFormatter(lang: string, options: Intl.DateTimeFormatOptions): Intl.DateTimeFormat {
    // Browsers do not ship an Intl locale for Moroccan Darija; use Arabic month names.
    const locale = lang === 'ary' ? 'ar' : lang;
    try {
      return new Intl.DateTimeFormat(locale, options);
    } catch {
      return new Intl.DateTimeFormat('en', options);
    }
  }
}
