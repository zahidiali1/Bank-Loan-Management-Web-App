import { HttpResponse } from '@angular/common/http';
import { Component, ElementRef, inject, signal, viewChild } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { ReportsService } from '../../../../core/api/reports.service';
import { AuthService } from '../../../../core/auth/auth.service';
import { I18nService } from '../../../../core/i18n/i18n.service';
import { TranslatePipe } from '../../../../core/i18n/translate.pipe';
import { LOAN_STATUSES, LOAN_STATUS_LABELS } from '../../../../core/models/loan.model';
import {
  CustomerImportResult,
  CustomerImportRowError,
  ReportExportFilters,
  ReportFormat,
  ReportOverview,
  ReportType,
} from '../../../../core/models/report.model';
import { UserRole } from '../../../../core/models/role';
import { MoneyPipe } from '../../../../core/pipes/money.pipe';

@Component({
  selector: 'app-reports-home-page',
  imports: [FormsModule, MoneyPipe, TranslatePipe],
  templateUrl: './reports-home.page.html',
  styleUrl: './reports-home.page.scss',
})
export class ReportsHomePage {
  private readonly reports = inject(ReportsService);
  private readonly auth = inject(AuthService);
  private readonly i18n = inject(I18nService);

  private readonly fileInput = viewChild<ElementRef<HTMLInputElement>>('fileInput');

  readonly overview = signal<ReportOverview | null>(null);
  readonly overviewLoading = signal(false);
  readonly overviewError = signal<string | null>(null);

  readonly customerStatus = signal('');
  readonly loanStatus = signal('');
  readonly repaymentFrom = signal('');
  readonly repaymentTo = signal('');
  readonly exporting = signal<string | null>(null);
  readonly exportError = signal<string | null>(null);

  readonly loanStatuses = LOAN_STATUSES;
  readonly loanStatusLabels = LOAN_STATUS_LABELS;

  readonly selectedFile = signal<File | null>(null);
  readonly importBusy = signal(false);
  readonly templateBusy = signal(false);
  readonly importErrors = signal<CustomerImportRowError[]>([]);
  readonly importError = signal<string | null>(null);
  readonly importSuccessCount = signal<number | null>(null);

  readonly canImport = () =>
    this.auth.hasAnyRole([UserRole.LoanOfficer, UserRole.LendingManager, UserRole.Admin]);

  constructor() {
    this.loadOverview();
  }

  loadOverview(): void {
    this.overviewLoading.set(true);
    this.overviewError.set(null);
    this.reports.overview().subscribe({
      next: (overview) => {
        this.overview.set(overview);
        this.overviewLoading.set(false);
      },
      error: () => {
        this.overviewError.set('Failed to load reports overview.');
        this.overviewLoading.set(false);
      },
    });
  }

  formatNumber(value: number): string {
    try {
      return new Intl.NumberFormat(this.i18n.language()).format(value);
    } catch {
      return String(value);
    }
  }

  exportReport(type: ReportType, format: ReportFormat): void {
    if (this.exporting() !== null) {
      return;
    }
    this.exporting.set(`${type}:${format}`);
    this.exportError.set(null);

    this.reports.exportReport(type, format, this.filtersFor(type)).subscribe({
      next: (response) => {
        this.saveBlob(response, `${type}-report.${format}`);
        this.exporting.set(null);
      },
      error: () => {
        this.exportError.set('Export failed. Please try again.');
        this.exporting.set(null);
      },
    });
  }

  downloadTemplate(): void {
    if (this.templateBusy() || this.importBusy()) {
      return;
    }
    this.templateBusy.set(true);
    this.importError.set(null);
    this.reports.downloadTemplate().subscribe({
      next: (response) => {
        this.saveBlob(response, 'customer-import-template.csv');
        this.templateBusy.set(false);
      },
      error: () => {
        this.templateBusy.set(false);
        this.importError.set('Unable to download the CSV template. Please try again.');
      },
    });
  }

  onFileSelected(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;
    this.selectedFile.set(file);
    this.importErrors.set([]);
    this.importError.set(null);
    this.importSuccessCount.set(null);
  }

  importCustomers(): void {
    const file = this.selectedFile();
    if (!file || this.importBusy() || this.templateBusy()) {
      return;
    }
    this.importBusy.set(true);
    this.importErrors.set([]);
    this.importError.set(null);
    this.importSuccessCount.set(null);

    this.reports.importCustomers(file).subscribe({
      next: (result: CustomerImportResult) => {
        this.importBusy.set(false);
        this.importSuccessCount.set(result.imported);
        this.selectedFile.set(null);
        const input = this.fileInput()?.nativeElement;
        if (input) {
          input.value = '';
        }
        this.loadOverview();
      },
      error: (error: unknown) => {
        this.importBusy.set(false);
        this.handleImportError(error);
      },
    });
  }

  private filtersFor(type: ReportType): ReportExportFilters {
    if (type === 'customers') {
      return { status: this.customerStatus() || undefined };
    }
    if (type === 'loans') {
      return { status: this.loanStatus() || undefined };
    }
    return {
      from: this.repaymentFrom() || undefined,
      to: this.repaymentTo() || undefined,
    };
  }

  private saveBlob(response: HttpResponse<Blob>, fallbackName: string): void {
    if (!response.body) {
      return;
    }
    const disposition = response.headers.get('Content-Disposition') ?? '';
    const match = /filename="?([^";]+)"?/i.exec(disposition);
    const filename = match?.[1]?.trim() || fallbackName;
    const url = URL.createObjectURL(response.body);
    try {
      const anchor = document.createElement('a');
      anchor.href = url;
      anchor.download = filename;
      anchor.rel = 'noopener';
      document.body.appendChild(anchor);
      anchor.click();
      anchor.remove();
    } finally {
      URL.revokeObjectURL(url);
    }
  }

  private handleImportError(error: unknown): void {
    const payload = (error as { error?: unknown } | null)?.error;
    let errors: unknown;
    let message: unknown;
    if (payload && typeof payload === 'object') {
      const body = payload as { errors?: unknown; message?: unknown };
      errors = body.errors;
      message = body.message;
    }
    const normalized = this.normalizeImportErrors(errors);
    if (normalized.length > 0) {
      this.importErrors.set(normalized);
      this.importError.set(null);
      return;
    }
    this.importErrors.set([]);
    this.importError.set(
      typeof message === 'string' && message.trim() !== ''
        ? message
        : 'Import failed. Please try again.',
    );
  }

  private normalizeImportErrors(raw: unknown): CustomerImportRowError[] {
    if (Array.isArray(raw)) {
      return raw
        .map((item): CustomerImportRowError | null => {
          if (typeof item === 'string') {
            return { row: 0, field: '', message: item };
          }
          if (!item || typeof item !== 'object') {
            return null;
          }
          const entry = item as { row?: unknown; field?: unknown; message?: unknown };
          const message = typeof entry.message === 'string' ? entry.message : '';
          if (message.trim() === '') {
            return null;
          }
          return {
            row: Number.isFinite(Number(entry.row)) ? Math.max(0, Number(entry.row)) : 0,
            field: typeof entry.field === 'string' ? entry.field : '',
            message,
          };
        })
        .filter((item): item is CustomerImportRowError => item !== null);
    }
    if (raw && typeof raw === 'object') {
      const list: CustomerImportRowError[] = [];
      for (const [field, value] of Object.entries(raw as Record<string, unknown>)) {
        const messages = Array.isArray(value) ? value : [value];
        for (const item of messages) {
          if (typeof item === 'string' && item.trim() !== '') {
            list.push({ row: 0, field, message: item });
          }
        }
      }
      return list;
    }
    if (typeof raw === 'string' && raw.trim() !== '') {
      return [{ row: 0, field: '', message: raw }];
    }
    return [];
  }
}
