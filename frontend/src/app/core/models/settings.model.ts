import { AuthUser } from '../auth/auth.models';

export type NotificationChannel = 'IN_APP' | 'EMAIL' | 'BOTH';

export interface NotificationChannelOption {
  value: NotificationChannel;
  icon: string;
}

export const NOTIFICATION_CHANNELS: readonly NotificationChannelOption[] = [
  { value: 'IN_APP', icon: 'bi-bell' },
  { value: 'EMAIL', icon: 'bi-envelope' },
  { value: 'BOTH', icon: 'bi-broadcast' },
];

export interface AccountUpdatePayload {
  language: string;
  displayCurrency: string;
  notificationChannel: NotificationChannel;
}

export interface AccountResponse {
  message: string;
  user: AuthUser;
}

export interface ExchangeRatesResponse {
  base: string;
  rates: Record<string, number>;
  fetchedAt: string;
  source: 'live' | 'fallback' | string;
}
