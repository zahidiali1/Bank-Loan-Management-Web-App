import { Pipe, PipeTransform, inject } from '@angular/core';
import { DisplayCurrencyService } from '../services/display-currency.service';

/**
 * Converts and formats a monetary amount into the user's display currency.
 * Impure so async rate loads and display-currency changes refresh rendered values.
 */
@Pipe({ name: 'money', standalone: true, pure: false })
export class MoneyPipe implements PipeTransform {
  private readonly currency = inject(DisplayCurrencyService);

  transform(value: string | number | null | undefined, fromCurrency: string | null | undefined): string {
    return this.currency.format(value, fromCurrency);
  }
}
