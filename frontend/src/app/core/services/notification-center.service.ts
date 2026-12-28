import { Injectable, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { Observable, tap } from 'rxjs';
import { NotificationsService } from '../api/notifications.service';
import {
  AppNotification,
  MarkAllReadResponse,
  MarkReadResponse,
  notificationRoute,
} from '../models/notification.model';

const POLL_INTERVAL_MS = 30_000;
const RECENT_LIMIT = 8;

/**
 * Keeps the topbar bell in sync with the API: polls for new notifications, exposes the
 * unread count and recent items, and raises browser desktop notifications for new arrivals.
 */
@Injectable({ providedIn: 'root' })
export class NotificationCenterService {
  private readonly api = inject(NotificationsService);
  private readonly router = inject(Router);

  readonly unreadCount = signal(0);
  readonly recent = signal<AppNotification[]>([]);

  private pollTimer: ReturnType<typeof setInterval> | null = null;
  private knownIds = new Set<string>();
  private primed = false;

  start(): void {
    if (this.pollTimer !== null) {
      return;
    }
    this.load(true);
    this.pollTimer = setInterval(() => this.load(false), POLL_INTERVAL_MS);
  }

  stop(): void {
    if (this.pollTimer !== null) {
      clearInterval(this.pollTimer);
      this.pollTimer = null;
    }
    this.knownIds.clear();
    this.primed = false;
    this.unreadCount.set(0);
    this.recent.set([]);
  }

  refresh(): void {
    this.load(false);
  }

  markRead(id: string): Observable<MarkReadResponse> {
    return this.api.markRead(id).pipe(
      tap((res) => {
        this.unreadCount.set(res.unreadCount);
        this.knownIds.add(id);
        this.recent.update((items) => items.map((item) => (item.id === id ? res.notification : item)));
      }),
    );
  }

  markAllRead(): Observable<MarkAllReadResponse> {
    return this.api.markAllRead().pipe(
      tap((res) => {
        this.unreadCount.set(0);
        const now = new Date().toISOString();
        this.recent.update((items) =>
          items.map((item) => (item.isRead ? item : { ...item, isRead: true, readAt: now })),
        );
      }),
    );
  }

  syncUnread(count: number): void {
    this.unreadCount.set(count);
  }

  private load(initial: boolean): void {
    if (initial) {
      this.primed = false;
    }
    this.api.list({ limit: RECENT_LIMIT }).subscribe({
      next: (res) => {
        const fresh = this.primed
          ? res.items.filter((item) => !item.isRead && !this.knownIds.has(item.id)).reverse()
          : [];
        for (const item of res.items) {
          this.knownIds.add(item.id);
        }
        this.primed = true;
        this.unreadCount.set(res.unreadCount);
        this.recent.set(res.items);
        fresh.forEach((item) => this.showDesktopNotification(item));
      },
      error: () => {
        // Keep the previous state when a background poll fails transiently.
      },
    });
  }

  private showDesktopNotification(item: AppNotification): void {
    if (typeof Notification === 'undefined' || Notification.permission !== 'granted') {
      return;
    }
    try {
      const desktop = new Notification(item.title, { body: item.message, tag: item.id });
      desktop.onclick = () => {
        window.focus();
        void this.router.navigate(notificationRoute(item));
        desktop.close();
      };
    } catch {
      // Some browsers reject constructing notifications outside a user gesture; in-app state still updates.
    }
  }
}
