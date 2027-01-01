import { Component, inject, input, output, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { DatabaseService } from '../../../../core/api/database.service';
import { TranslatePipe } from '../../../../core/i18n/translate.pipe';
import { DatabaseColumnType, DatabaseTableDetail } from '../../../../core/models/database.model';
import { apiErrorMessage } from '../../../../core/utils/api-error';

const IDENTIFIER_RE = /^[A-Za-z_][A-Za-z0-9_]{0,62}$/;

@Component({
  selector: 'app-add-column',
  imports: [FormsModule, TranslatePipe],
  templateUrl: './add-column.component.html',
  styleUrl: './add-column.component.scss',
})
export class AddColumnComponent {
  private readonly db = inject(DatabaseService);

  readonly table = input.required<DatabaseTableDetail>();
  readonly added = output<void>();
  readonly cancelled = output<void>();

  readonly name = signal('');
  readonly type = signal<DatabaseColumnType>('string');
  readonly nullable = signal(true);
  readonly defaultValue = signal('');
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

  submit(): void {
    if (this.saving()) {
      return;
    }
    this.error.set(null);

    const columnName = this.name().trim();
    if (!columnName) {
      this.error.set('Column name is required.');
      return;
    }
    if (!IDENTIFIER_RE.test(columnName)) {
      this.error.set('Column name must be a valid SQL identifier.');
      return;
    }
    if (this.table().columns.some((c) => c.name.toLowerCase() === columnName.toLowerCase())) {
      this.error.set('A column with this name already exists.');
      return;
    }
    if (!this.nullable() && this.defaultValue().trim() === '') {
      this.error.set('A default value is required for a non-nullable column.');
      return;
    }

    this.saving.set(true);
    this.db
      .addColumn(this.table().name, {
        name: columnName,
        type: this.type(),
        nullable: this.nullable(),
        default: this.defaultValue().trim() === '' ? null : this.defaultValue().trim(),
      })
      .subscribe({
        next: () => {
          this.saving.set(false);
          this.added.emit();
        },
        error: (err) => {
          this.saving.set(false);
          this.error.set(apiErrorMessage(err, 'Save failed.'));
        },
      });
  }
}
