import { DatePipe, NgClass } from '@angular/common';
import { Component, OnDestroy, effect, inject, signal, untracked } from '@angular/core';
import { Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { AuthService } from '../../core/auth/auth.service';
import { I18nService } from '../../core/i18n/i18n.service';
import { TranslatePipe } from '../../core/i18n/translate.pipe';
import {
  AppNotification,
  notificationIcon,
  notificationRoute,
  notificationTone,
} from '../../core/models/notification.model';
import { ROLE_LABELS, UserRole } from '../../core/models/role';
import { DisplayCurrencyService } from '../../core/services/display-currency.service';
import { NotificationCenterService } from '../../core/services/notification-center.service';

interface NavItem {
  label: string;
  icon: string;
  route: string;
  roles: readonly UserRole[];
  note?: string;
}

@Component({
  selector: 'app-shell',
  imports: [DatePipe, NgClass, RouterLink, RouterLinkActive, RouterOutlet, TranslatePipe],
  templateUrl: './shell.component.html',
  styleUrl: './shell.component.scss',
})
export class ShellComponent implements OnDestroy {
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);
  private readonly i18n = inject(I18nService);
  private readonly currency = inject(DisplayCurrencyService);
  readonly notificationCenter = inject(NotificationCenterService);

  readonly appName = 'Bank & Loan Management';
  readonly sidebarOpen = signal(true);
  readonly notificationsOpen = signal(false);
  readonly notificationIcon = notificationIcon;
  readonly notificationTone = notificationTone;
  readonly currentYear = new Date().getFullYear();
  readonly currentUser = this.auth.currentUser;
  readonly currentRole = this.auth.currentRole;
  readonly roleLabel = () => {
    const role = this.currentRole();
    return role ? ROLE_LABELS[role] : 'Guest';
  };
  readonly userInitials = () => {
    const user = this.currentUser();
    if (!user) return '?';
    const initials = `${user.firstName?.[0] ?? ''}${user.lastName?.[0] ?? ''}`.trim();
    return (initials || user.email.slice(0, 2)).toUpperCase();
  };

  private readonly allRoles: readonly UserRole[] = [
    UserRole.LoanOfficer,
    UserRole.CreditAnalyst,
    UserRole.LendingManager,
    UserRole.Admin,
  ];

  readonly navItems: readonly NavItem[] = [
    { label: 'Dashboard', icon: 'bi-speedometer2', route: '/dashboard', roles: this.allRoles },
    { label: 'Customers', icon: 'bi-people', route: '/customers', roles: this.allRoles },
    { label: 'Loan offers', icon: 'bi-briefcase', route: '/loans/offers', roles: [UserRole.LendingManager, UserRole.Admin] },
    { label: 'Loan simulator', icon: 'bi-calculator', route: '/loans/simulator', roles: this.allRoles },
    { label: 'Applications', icon: 'bi-file-earmark-text', route: '/loans/applications', roles: this.allRoles },
    { label: 'Loans', icon: 'bi-bank', route: '/loans/loans', roles: this.allRoles },
    { label: 'Repayments', icon: 'bi-cash-coin', route: '/loans/repayments', roles: [UserRole.LoanOfficer, UserRole.LendingManager, UserRole.Admin] },
    { label: 'Reports', icon: 'bi-bar-chart-line', route: '/reports', roles: this.allRoles, note: 'Phase 10' },
    { label: 'Audit log', icon: 'bi-shield-check', route: '/audit-log', roles: [UserRole.LendingManager, UserRole.Admin], note: 'Phase 9' },
    { label: 'Settings', icon: 'bi-sliders', route: '/settings', roles: this.allRoles },
    { label: 'Administration', icon: 'bi-gear', route: '/admin', roles: [UserRole.Admin] },
  ];

  readonly visibleNavItems = () => this.navItems.filter((item) => this.auth.hasAnyRole(item.roles));

  constructor() {
    effect(() => {
      const user = this.auth.currentUser();
      if (!user) {
        return;
      }
      untracked(() => {
        this.i18n.setLanguage(user.language);
        this.currency.setDisplayCurrency(user.displayCurrency);
        this.currency.loadRates();
      });
    });
    this.notificationCenter.start();
  }

  ngOnDestroy(): void {
    this.notificationCenter.stop();
  }

  toggleSidebar(): void {
    this.sidebarOpen.update((value) => !value);
  }

  toggleNotifications(): void {
    const next = !this.notificationsOpen();
    this.notificationsOpen.set(next);
    if (next) {
      this.notificationCenter.refresh();
    }
  }

  closeNotifications(): void {
    this.notificationsOpen.set(false);
  }

  openNotification(notification: AppNotification): void {
    this.closeNotifications();
    if (!notification.isRead) {
      this.notificationCenter.markRead(notification.id).subscribe({ error: () => undefined });
    }
    void this.router.navigate(notificationRoute(notification));
  }

  markAllNotificationsRead(): void {
    this.notificationCenter.markAllRead().subscribe({ error: () => undefined });
  }

  logout(): void {
    this.auth.logout().subscribe(() => {
      void this.router.navigate(['/login']);
    });
  }
}
