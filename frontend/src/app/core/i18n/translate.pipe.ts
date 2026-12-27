import { Pipe, PipeTransform, inject } from '@angular/core';
import { I18nService } from './i18n.service';

/**
 * Impure so that switching language in Settings updates every rendered label.
 * Keys are the English source phrases themselves.
 */
@Pipe({ name: 't', standalone: true, pure: false })
export class TranslatePipe implements PipeTransform {
  private readonly i18n = inject(I18nService);

  transform(key: string | number | null | undefined, params?: Record<string, string | number>): string {
    if (key === null || key === undefined) {
      return '';
    }
    return this.i18n.t(String(key), params);
  }
}
