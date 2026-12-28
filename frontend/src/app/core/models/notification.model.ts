import { NotificationChannel } from './settings.model';

export interface AppNotification {
  id: string;
  type: string;
  title: string;
  message: string;
  relatedEntityType: string | null;
  relatedEntityId: string | null;
  channel: NotificationChannel;
  isRead: boolean;
  readAt: string | null;
  emailSentAt: string | null;
  createdAt: string;
}

export interface NotificationListResponse {
  items: AppNotification[];
  unreadCount: number;
  pagination: { page: number; limit: number; total: number; pages: number };
}

export interface UnreadCountResponse {
  unreadCount: number;
}

export interface MarkReadResponse {
  notification: AppNotification;
  unreadCount: number;
}

export interface MarkAllReadResponse {
  updated: number;
  unreadCount: number;
}

export function notificationRoute(notification: AppNotification): string[] {
  const id = notification.relatedEntityId;
  if (!id) {
    return ['/notifications'];
  }
  switch (notification.relatedEntityType) {
    case 'LoanApplication':
      return ['/loans/applications', id];
    case 'Loan':
      return ['/loans/loans', id];
    case 'Installment':
      return ['/loans/loans'];
    default:
      return ['/notifications'];
  }
}

export function notificationIcon(type: string): string {
  switch (type) {
    case 'APPLICATION_SUBMITTED':
      return 'bi-file-earmark-plus';
    case 'APPLICATION_UNDER_REVIEW':
      return 'bi-search';
    case 'APPLICATION_APPROVED':
      return 'bi-check-circle';
    case 'APPLICATION_REJECTED':
      return 'bi-x-circle';
    case 'LOAN_DISBURSED':
      return 'bi-bank';
    case 'REPAYMENT_RECORDED':
      return 'bi-cash-coin';
    case 'PAYMENT_DUE':
      return 'bi-calendar-event';
    case 'INSTALLMENT_OVERDUE':
      return 'bi-exclamation-triangle';
    default:
      return 'bi-bell';
  }
}

export function notificationTone(type: string): 'success' | 'danger' | 'warning' | 'info' | 'primary' | 'neutral' {
  switch (type) {
    case 'APPLICATION_APPROVED':
    case 'LOAN_DISBURSED':
    case 'REPAYMENT_RECORDED':
      return 'success';
    case 'APPLICATION_REJECTED':
    case 'INSTALLMENT_OVERDUE':
      return 'danger';
    case 'PAYMENT_DUE':
    case 'APPLICATION_UNDER_REVIEW':
      return 'warning';
    case 'APPLICATION_SUBMITTED':
      return 'info';
    default:
      return 'neutral';
  }
}
