import { HttpResponse } from '@angular/common/http';
import { Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { RouterLink } from '@angular/router';
import { DatabaseService } from '../../../../core/api/database.service';
import { I18nService } from '../../../../core/i18n/i18n.service';
import { TranslatePipe } from '../../../../core/i18n/translate.pipe';
import {
  DatabaseColumn,
  DatabaseRowsResponse,
  DatabaseTableDetail,
  DatabaseTableSummary,
} from '../../../../core/models/database.model';
import { apiErrorMessage } from '../../../../core/utils/api-error';
import { AddColumnComponent } from './add-column.component';
import { AddTableComponent } from './add-table.component';
import { RowEditorComponent } from './row-editor.component';
import { SqlConsoleComponent } from './sql-console.component';

@Component({
  selector: 'app-database-browser-page',
  imports: [
    FormsModule,
    RouterLink,
    TranslatePipe,
    RowEditorComponent,
    SqlConsoleComponent,
    AddTableComponent,
    AddColumnComponent,
  ],
  templateUrl: './database-browser.page.html',
  styleUrl: './database-browser.page.scss',
})
export class DatabaseBrowserPage {
  private readonly db = inject(DatabaseService);
  private readonly i18n = inject(I18nService);

  readonly tables = signal<DatabaseTableSummary[]>([]);
  readonly tablesLoading = signal(false);
  readonly tablesError = signal<string | null>(null);
  readonly tableQuery = signal('');

  readonly selectedName = signal<string | null>(null);
  readonly detail = signal<DatabaseTableDetail | null>(null);
  readonly rows = signal<Record<string, unknown>[]>([]);
  readonly rowsLoading = signal(false);
  readonly rowsError = signal<string | null>(null);

  readonly q = signal('');
  readonly sortBy = signal<string>('');
  readonly sortDir = signal<'asc' | 'desc'>('desc');
  readonly page = signal(1);
  readonly pages = signal(1);
  readonly total = signal(0);
  readonly pageSize = 25;

  readonly exporting = signal(false);
  readonly busyRowId = signal<string | null>(null);

  readonly editorOpen = signal(false);
  readonly editingRow = signal<Record<string, unknown> | null>(null);
  readonly editorTable = computed(() => (this.editorOpen() ? this.detail() : null));

  readonly addTableOpen = signal(false);
  readonly addColumnOpen = signal(false);
  readonly canEditRows = computed(() => (this.detail()?.primaryKey.length ?? 0) > 0);

  readonly filteredTables = computed(() => {
    const term = this.tableQuery().trim().toLowerCase();
    const all = this.tables();
    if (term === '') {
      return all;
    }
    return all.filter((t) => t.name.toLowerCase().includes(term));
  });

  constructor() {
    this.loadTables();
  }

  loadTables(selectName?: string): void {
    this.tablesLoading.set(true);
    this.tablesError.set(null);
    this.db.tables().subscribe({
      next: (res) => {
        this.tables.set(res.items);
        this.tablesLoading.set(false);
        const target = selectName ?? this.selectedName() ?? res.items[0]?.name ?? null;
        if (target && target !== this.selectedName()) {
          this.selectTable(target);
        }
      },
      error: (err) => {
        this.tablesError.set(apiErrorMessage(err, 'Failed to load database tables.'));
        this.tablesLoading.set(false);
      },
    });
  }

  selectTable(name: string): void {
    if (name === this.selectedName() && this.detail()) {
      return;
    }
    this.selectedName.set(name);
    this.detail.set(null);
    this.rows.set([]);
    this.page.set(1);
    this.q.set('');
    this.sortBy.set('');
    this.sortDir.set('desc');
    this.rowsError.set(null);

    this.db.table(name).subscribe({
      next: (res) => {
        this.detail.set(res.table);
        this.sortBy.set(res.table.primaryKey[0] ?? res.table.columns[0]?.name ?? '');
        this.loadRows();
      },
      error: (err) => {
        this.rowsError.set(apiErrorMessage(err, 'Failed to load database tables.'));
      },
    });
  }

  loadRows(): void {
    const name = this.selectedName();
    if (!name) {
      return;
    }
    this.rowsLoading.set(true);
    this.rowsError.set(null);
    this.db
      .rows(name, {
        q: this.q(),
        sortBy: this.sortBy(),
        sortDir: this.sortDir(),
        page: this.page(),
        limit: this.pageSize,
      })
      .subscribe({
        next: (res: DatabaseRowsResponse) => {
          this.rows.set(res.items);
          this.page.set(res.page);
          this.pages.set(Math.max(1, res.pages));
          this.total.set(res.total);
          this.sortBy.set(res.sortBy);
          this.sortDir.set(res.sortDir);
          this.rowsLoading.set(false);
        },
        error: (err) => {
          this.rowsError.set(apiErrorMessage(err, 'Failed to load rows.'));
          this.rowsLoading.set(false);
        },
      });
  }

  applySearch(): void {
    this.page.set(1);
    this.loadRows();
  }

  toggleSort(column: string): void {
    if (this.sortBy() === column) {
      this.sortDir.set(this.sortDir() === 'asc' ? 'desc' : 'asc');
    } else {
      this.sortBy.set(column);
      this.sortDir.set('asc');
    }
    this.page.set(1);
    this.loadRows();
  }

  sortIcon(column: string): string {
    if (this.sortBy() !== column) {
      return 'bi-arrow-down-up text-secondary opacity-50';
    }
    return this.sortDir() === 'asc' ? 'bi-sort-up' : 'bi-sort-down';
  }

  goToPage(next: number): void {
    if (next < 1 || next > this.pages() || next === this.page()) {
      return;
    }
    this.page.set(next);
    this.loadRows();
  }

  openCreate(): void {
    this.editingRow.set(null);
    this.editorOpen.set(true);
  }

  openEdit(row: Record<string, unknown>): void {
    this.editingRow.set(row);
    this.editorOpen.set(true);
  }

  closeEditor(): void {
    this.editorOpen.set(false);
    this.editingRow.set(null);
  }

  onRowSaved(): void {
    this.closeEditor();
    this.loadRows();
    this.loadTables(this.selectedName() ?? undefined);
  }

  onTableCreated(name: string): void {
    this.addTableOpen.set(false);
    this.loadTables(name);
  }

  onColumnAdded(): void {
    this.addColumnOpen.set(false);
    this.refreshDetail();
  }

  refreshDetail(): void {
    const name = this.selectedName();
    if (!name) {
      return;
    }
    this.db.table(name).subscribe({
      next: (res) => {
        this.detail.set(res.table);
        this.loadRows();
      },
      error: (err) => {
        this.rowsError.set(apiErrorMessage(err, 'Failed to load database tables.'));
      },
    });
  }

  deleteRow(row: Record<string, unknown>): void {
    const detail = this.detail();
    const name = this.selectedName();
    if (!detail || !name || this.busyRowId() !== null) {
      return;
    }
    const primaryKey: Record<string, unknown> = {};
    const labelParts: string[] = [];
    for (const pk of detail.primaryKey) {
      primaryKey[pk] = row[pk];
      labelParts.push(String(row[pk]));
    }
    const confirmed = window.confirm(
      this.i18n.t('Delete row {id} from table {table}? This cannot be undone.', {
        id: labelParts.join(' | '),
        table: name,
      }),
    );
    if (!confirmed) {
      return;
    }
    this.busyRowId.set(labelParts.join('|'));
    this.rowsError.set(null);
    this.db.deleteRow(name, primaryKey).subscribe({
      next: () => {
        this.busyRowId.set(null);
        this.loadRows();
        this.loadTables(name);
      },
      error: (err) => {
        this.busyRowId.set(null);
        this.rowsError.set(apiErrorMessage(err, 'Action failed.'));
      },
    });
  }

  exportCsv(): void {
    const name = this.selectedName();
    if (!name || this.exporting()) {
      return;
    }
    this.exporting.set(true);
    this.rowsError.set(null);
    this.db
      .exportTable(name, {
        q: this.q(),
        sortBy: this.sortBy(),
        sortDir: this.sortDir(),
      })
      .subscribe({
        next: (response) => {
          this.saveBlob(response, `${name}-export.csv`);
          this.exporting.set(false);
        },
        error: (err) => {
          this.exporting.set(false);
          this.rowsError.set(apiErrorMessage(err, 'Export failed. Please try again.'));
        },
      });
  }

  onDatabaseChanged(): void {
    this.loadTables(this.selectedName() ?? undefined);
  }

  columnNames(): string[] {
    return this.detail()?.columns.map((c) => c.name) ?? [];
  }

  columnMeta(name: string): DatabaseColumn | undefined {
    return this.detail()?.columns.find((c) => c.name === name);
  }

  cellText(value: unknown): string {
    if (value === null || value === undefined) {
      return 'NULL';
    }
    if (typeof value === 'object') {
      return JSON.stringify(value);
    }
    return String(value);
  }

  rowKey(row: Record<string, unknown>): string {
    const pk = this.detail()?.primaryKey ?? [];
    return pk.map((k) => String(row[k] ?? '')).join('|') || JSON.stringify(row).slice(0, 80);
  }

  isBusy(row: Record<string, unknown>): boolean {
    return this.busyRowId() === this.rowKey(row);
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
}
