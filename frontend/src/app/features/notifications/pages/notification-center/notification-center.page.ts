import { DatePipe, NgClass } from '@angular/common';
import { Component, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { NotificationsService } from '../../../../core/api/notifications.service';
import { TranslatePipe } from '../../../../core/i18n/translate.pipe';
import {
  AppNotification,
  notificationIcon,
  notificationRoute,
  notificationTone,
} from '../../../../core/models/notification.model';
import { NotificationCenterService } from '../../../../core/services/notification-center.service';

@Component({
  selector: 'app-notification-center-page',
  imports: [DatePipe, NgClass, RouterLink, TranslatePipe],
  templateUrl: './notification-center.page.html',
  styleUrl: './notification-center.page.scss',
})
export class NotificationCenterPage {
  private readonly api = inject(NotificationsService);
  readonly center = inject(NotificationCenterService);

  readonly items = signal<AppNotification[]>([]);
  readonly total = signal(0);
  readonly page = signal(1);
  readonly pages = signal(1);
  readonly unreadOnly = signal(false);
  readonly loading = signal(false);
  readonly markingAll = signal(false);
  readonly busyId = signal<string | null>(null);
  readonly error = signal<string | null>(null);

  readonly icon = notificationIcon;
  readonly tone = notificationTone;
  private readonly pageSize = 10;

  constructor() {
    this.load();
  }

  load(): void {
    this.loading.set(true);
    this.error.set(null);
    this.api.list({ page: this.page(), limit: this.pageSize, unread: this.unreadOnly() }).subscribe({
      next: (res) => {
        this.items.set(res.items);
        this.total.set(res.pagination.total);
        this.pages.set(res.pagination.pages);
        this.center.syncUnread(res.unreadCount);
        this.loading.set(false);
      },
      error: (err) => {
        this.error.set(err?.error?.message ?? 'Failed to load notifications.');
        this.loading.set(false);
      },
    });
  }

  setFilter(unreadOnly: boolean): void {
    if (this.unreadOnly() === unreadOnly) {
      return;
    }
    this.unreadOnly.set(unreadOnly);
    this.page.set(1);
    this.load();
  }

  goToPage(page: number): void {
    if (page < 1 || page > this.pages() || page === this.page()) {
      return;
    }
    this.page.set(page);
    this.load();
  }

  markRead(item: AppNotification): void {
    if (item.isRead || this.busyId()) {
      return;
    }
    this.busyId.set(item.id);
    this.center.markRead(item.id).subscribe({
      next: (res) => {
        this.busyId.set(null);
        if (this.unreadOnly()) {
          this.load();
          return;
        }
        this.items.update((items) => items.map((entry) => (entry.id === item.id ? res.notification : entry)));
      },
      error: (err) => {
        this.busyId.set(null);
        this.error.set(err?.error?.message ?? 'Failed to update notification.');
      },
    });
  }

  markAllRead(): void {
    if (this.center.unreadCount() === 0 || this.markingAll()) {
      return;
    }
    this.markingAll.set(true);
    this.center.markAllRead().subscribe({
      next: () => {
        this.markingAll.set(false);
        this.load();
      },
      error: (err) => {
        this.markingAll.set(false);
        this.error.set(err?.error?.message ?? 'Failed to update notifications.');
      },
    });
  }

  routeFor(item: AppNotification): string[] {
    return notificationRoute(item);
  }

  hasRelated(item: AppNotification): boolean {
    return item.relatedEntityId !== null;
  }
}
