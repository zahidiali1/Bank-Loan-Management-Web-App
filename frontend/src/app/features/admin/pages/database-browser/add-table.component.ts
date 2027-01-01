import { Component, inject, output, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { DatabaseService } from '../../../../core/api/database.service';
import { TranslatePipe } from '../../../../core/i18n/translate.pipe';
import { DatabaseColumnType, NewColumnDefinition } from '../../../../core/models/database.model';
import { apiErrorMessage } from '../../../../core/utils/api-error';

interface ColumnDraft {
  name: string;
  type: DatabaseColumnType;
  nullable: boolean;
}

const IDENTIFIER_RE = /^[A-Za-z_][A-Za-z0-9_]{0,62}$/;

@Component({
  selector: 'app-add-table',
  imports: [FormsModule, TranslatePipe],
  templateUrl: './add-table.component.html',
  styleUrl: './add-table.component.scss',
})
export class AddTableComponent {
  private readonly db = inject(DatabaseService);

  readonly created = output<string>();
  readonly cancelled = output<void>();

  readonly tableName = signal('');
  readonly idType = signal<'serial' | 'uuid' | 'none'>('serial');
  readonly columns = signal<ColumnDraft[]>([{ name: '', type: 'string', nullable: true }]);
  readonly saving = signal(false);
  readonly error = signal<string | null>(null);

  readonly typeOptions: ReadonlyArray<{ value: DatabaseColumnType; label: string }> = [
    { value: 'string', label: 'VARCHAR(255)' },
    { value: 'text', label: 'TEXT' },
    { value: 'integer', label: 'INTEGER' },
    { value: 'bigint', label: 'BIGINT' },
    { value: 'decimal', label: 'DECIMAL(14,2)' },
    { value: 'boolean', label: 'BOOLEAN' },
    { value: 'date', label: 'DATE' },
    { value: 'datetime', label: 'TIMESTAMPTZ' },
    { value: 'json', label: 'JSONB' },
    { value: 'uuid', label: 'UUID' },
  ];

  addColumn(): void {
    this.columns.update((list) => [...list, { name: '', type: 'string', nullable: true }]);
  }

  removeColumn(index: number): void {
    this.columns.update((list) => list.filter((_, i) => i !== index));
  }

  updateColumn(index: number, patch: Partial<ColumnDraft>): void {
    this.columns.update((list) => list.map((col, i) => (i === index ? { ...col, ...patch } : col)));
  }

  create(): void {
    if (this.saving()) {
      return;
    }
    this.error.set(null);

    const name = this.tableName().trim();
    if (!name) {
      this.error.set('Table name is required.');
      return;
    }
    if (!IDENTIFIER_RE.test(name)) {
      this.error.set('Table name must be a valid SQL identifier.');
      return;
    }

    const definitions: NewColumnDefinition[] = [];
    const seen = new Set<string>(['id']);
    for (const draft of this.columns()) {
      const columnName = draft.name.trim();
      if (columnName === '') {
        continue;
      }
      if (!IDENTIFIER_RE.test(columnName)) {
        this.error.set('Column name must be a valid SQL identifier.');
        return;
      }
      const lower = columnName.toLowerCase();
      if (seen.has(lower)) {
        this.error.set('A column with this name already exists.');
        return;
      }
      seen.add(lower);
      definitions.push({ name: columnName, type: draft.type, nullable: draft.nullable });
    }

    this.saving.set(true);
    this.db.createTable({ name, idType: this.idType(), columns: definitions }).subscribe({
      next: (res) => {
        this.saving.set(false);
        this.created.emit(res.table.name);
      },
      error: (err) => {
        this.saving.set(false);
        this.error.set(apiErrorMessage(err, 'Save failed.'));
      },
    });
  }
}
