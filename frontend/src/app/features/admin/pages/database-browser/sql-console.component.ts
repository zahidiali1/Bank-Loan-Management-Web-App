import { Component, inject, output, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { DatabaseService } from '../../../../core/api/database.service';
import { I18nService } from '../../../../core/i18n/i18n.service';
import { TranslatePipe } from '../../../../core/i18n/translate.pipe';
import { SqlResult } from '../../../../core/models/database.model';
import { apiErrorMessage } from '../../../../core/utils/api-error';

const WRITE_KEYWORDS = ['INSERT', 'UPDATE', 'DELETE', 'DROP', 'ALTER', 'CREATE', 'TRUNCATE', 'GRANT', 'REVOKE', 'REPLACE'];

@Component({
  selector: 'app-sql-console',
  imports: [FormsModule, TranslatePipe],
  templateUrl: './sql-console.component.html',
  styleUrl: './sql-console.component.scss',
})
export class SqlConsoleComponent {
  private readonly db = inject(DatabaseService);
  private readonly i18n = inject(I18nService);

  readonly sql = signal('');
  readonly running = signal(false);
  readonly result = signal<SqlResult | null>(null);
  readonly error = signal<string | null>(null);
  readonly showResults = signal(false);
  readonly changed = output<void>();

  run(): void {
    const statement = this.sql().trim();
    if (!statement || this.running()) {
      return;
    }
    if (this.looksLikeWrite(statement)) {
      const confirmed = window.confirm(
        this.i18n.t(
          'This statement changes data or structure and will run immediately against the live database. Continue?',
        ),
      );
      if (!confirmed) {
        return;
      }
    }

    this.running.set(true);
    this.error.set(null);
    this.result.set(null);
    this.db.executeSql(statement).subscribe({
      next: (res) => {
        this.running.set(false);
        this.result.set(res);
        this.showResults.set(true);
        if (res.kind === 'statement') {
          this.changed.emit();
        }
      },
      error: (err) => {
        this.running.set(false);
        this.error.set(apiErrorMessage(err, 'SQL execution failed.'));
      },
    });
  }

  clear(): void {
    this.sql.set('');
    this.result.set(null);
    this.error.set(null);
  }

  looksLikeWrite(statement: string): boolean {
    const first = (statement.replace(/^\s*\(/, '').split(/\s+/)[0] ?? '').toUpperCase();
    if (WRITE_KEYWORDS.includes(first)) {
      return true;
    }
    // WITH ... INSERT/UPDATE/DELETE ...
    if (first === 'WITH' && /\b(INSERT|UPDATE|DELETE)\b/i.test(statement)) {
      return true;
    }
    return false;
  }

  cell(value: unknown): string {
    if (value === null || value === undefined) {
      return 'NULL';
    }
    if (typeof value === 'object') {
      return JSON.stringify(value);
    }
    return String(value);
  }
}
