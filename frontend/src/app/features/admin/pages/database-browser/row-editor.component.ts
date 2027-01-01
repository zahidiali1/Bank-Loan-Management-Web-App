import { Component, OnInit, inject, input, output, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { DatabaseService } from '../../../../core/api/database.service';
import { TranslatePipe } from '../../../../core/i18n/translate.pipe';
import { DatabaseColumn, DatabaseTableDetail } from '../../../../core/models/database.model';
import { apiErrorMessage } from '../../../../core/utils/api-error';

type FieldMode = 'value' | 'null' | 'default';

@Component({
  selector: 'app-row-editor',
  imports: [FormsModule, TranslatePipe],
  templateUrl: './row-editor.component.html',
  styleUrl: './row-editor.component.scss',
})
export class RowEditorComponent implements OnInit {
  private readonly db = inject(DatabaseService);

  readonly table = input.required<DatabaseTableDetail>();
  readonly row = input<Record<string, unknown> | null>(null);

  readonly saved = output<Record<string, unknown>>();
  readonly cancelled = output<void>();

  readonly texts = signal<Record<string, string>>({});
  readonly modes = signal<Record<string, FieldMode>>({});
  readonly saving = signal(false);
  readonly error = signal<string | null>(null);

  ngOnInit(): void {
    const table = this.table();
    const existing = this.row();
    const texts: Record<string, string> = {};
    const modes: Record<string, FieldMode> = {};

    for (const col of table.columns) {
      if (existing) {
        const value = existing[col.name];
        if (value === null || value === undefined) {
          modes[col.name] = 'null';
          texts[col.name] = '';
        } else {
          modes[col.name] = 'value';
          texts[col.name] = this.toText(value, col);
        }
      } else {
        const preset = this.createPreset(col);
        if (preset !== null) {
          // Generated values such as uuid ids or timestamps are ready to submit.
          modes[col.name] = 'value';
          texts[col.name] = preset;
        } else if (col.hasDefault || col.nullable || col.autoincrement) {
          // Optional / database-managed columns can be omitted from the insert.
          modes[col.name] = 'default';
          texts[col.name] = '';
        } else {
          // Required business columns start empty and editable.
          modes[col.name] = 'value';
          texts[col.name] = '';
        }
      }
    }

    this.texts.set(texts);
    this.modes.set(modes);
  }

  isCreate(): boolean {
    return this.row() === null;
  }

  allowDefault(col: DatabaseColumn): boolean {
    return this.isCreate() && (col.hasDefault || col.nullable);
  }

  isRequired(col: DatabaseColumn): boolean {
    return !col.nullable && !col.hasDefault;
  }

  effectiveValue(col: DatabaseColumn): string {
    const mode = this.modes()[col.name] ?? 'value';
    if (mode === 'null') {
      return '__null__';
    }
    if (mode === 'default') {
      return '__default__';
    }
    return this.texts()[col.name] ?? '';
  }

  onValue(col: DatabaseColumn, value: string): void {
    if (value === '__null__') {
      this.setMode(col, 'null');
      return;
    }
    if (value === '__default__') {
      this.setMode(col, 'default');
      return;
    }
    this.setMode(col, 'value');
    this.texts.update((current) => ({ ...current, [col.name]: value }));
  }

  setMode(col: DatabaseColumn, mode: FieldMode): void {
    this.modes.update((current) => ({ ...current, [col.name]: mode }));
    if (mode === 'value' && (this.texts()[col.name] ?? '') === '') {
      const preset = this.createPreset(col);
      if (preset !== null) {
        this.texts.update((current) => ({ ...current, [col.name]: preset }));
      }
    }
  }

  generateUuid(col: DatabaseColumn): void {
    this.setMode(col, 'value');
    this.texts.update((current) => ({ ...current, [col.name]: crypto.randomUUID() }));
  }

  fillNow(col: DatabaseColumn): void {
    this.setMode(col, 'value');
    const value = col.category === 'date' ? this.todayInput() : this.nowLocalInput();
    this.texts.update((current) => ({ ...current, [col.name]: value }));
  }

  inputType(col: DatabaseColumn): string {
    switch (col.category) {
      case 'integer':
        return 'number';
      case 'decimal':
        return 'text';
      case 'date':
        return 'date';
      case 'datetime':
        return 'datetime-local';
      case 'uuid':
      case 'binary':
        return 'text';
      default:
        return 'text';
    }
  }

  save(): void {
    if (this.saving()) {
      return;
    }
    this.error.set(null);

    const table = this.table();
    const values: Record<string, unknown> = {};

    for (const col of table.columns) {
      if (!this.isCreate() && col.primaryKey) {
        continue;
      }
      const mode = this.modes()[col.name] ?? 'value';
      if (mode === 'default') {
        continue;
      }
      if (mode === 'null') {
        values[col.name] = null;
        continue;
      }
      const raw = (this.texts()[col.name] ?? '').trim();
      if (raw === '') {
        if (this.isRequired(col)) {
          this.error.set(`Column "${col.name}" is required.`);
          return;
        }
        values[col.name] = col.nullable ? null : '';
        continue;
      }
      values[col.name] = raw;
    }

    this.saving.set(true);
    const existing = this.row();

    if (this.isCreate()) {
      this.db.createRow(table.name, values).subscribe({
        next: (res) => {
          this.saving.set(false);
          this.saved.emit(res.row);
        },
        error: (err) => {
          this.saving.set(false);
          this.error.set(apiErrorMessage(err, 'Save failed.'));
        },
      });
      return;
    }

    const primaryKey: Record<string, unknown> = {};
    for (const pk of table.primaryKey) {
      primaryKey[pk] = existing?.[pk];
    }
    this.db.updateRow(table.name, primaryKey, values).subscribe({
      next: (res) => {
        this.saving.set(false);
        this.saved.emit(res.row);
      },
      error: (err) => {
        this.saving.set(false);
        this.error.set(apiErrorMessage(err, 'Save failed.'));
      },
    });
  }

  private createPreset(col: DatabaseColumn): string | null {
    if (col.primaryKey && (col.category === 'uuid' || col.category === 'binary')) {
      return crypto.randomUUID();
    }
    if (col.name === 'created_at' || col.name === 'updated_at') {
      return this.nowLocalInput();
    }
    if (col.category === 'datetime' && !col.nullable && !col.hasDefault) {
      return this.nowLocalInput();
    }
    if (col.category === 'date' && !col.nullable && !col.hasDefault) {
      return this.todayInput();
    }
    return null;
  }

  private toText(value: unknown, col: DatabaseColumn): string {
    if (value === null || value === undefined) {
      return '';
    }
    if (col.category === 'boolean') {
      return value === true || value === 1 || value === '1' || value === 'true' ? 'true' : 'false';
    }
    if (col.category === 'datetime' && typeof value === 'string') {
      return value.slice(0, 19);
    }
    if (col.category === 'date' && typeof value === 'string') {
      return value.slice(0, 10);
    }
    if (typeof value === 'object') {
      return JSON.stringify(value, null, 2);
    }
    return String(value);
  }

  private nowLocalInput(): string {
    const d = new Date();
    const pad = (n: number): string => String(n).padStart(2, '0');
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}T${pad(d.getHours())}:${pad(d.getMinutes())}:${pad(d.getSeconds())}`;
  }

  private todayInput(): string {
    return this.nowLocalInput().slice(0, 10);
  }
}
