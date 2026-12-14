import { NgClass } from '@angular/common';
import { Component, inject, signal } from '@angular/core';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { AuthService } from '../../core/auth/auth.service';
import { ROLE_LABELS, UserRole } from '../../core/models/role';

interface NavItem {
  label: string;
  icon: string;
  route: string;
  roles: readonly UserRole[];
  note?: string;
}

@Component({
  selector: 'app-shell',
  imports: [NgClass, RouterLink, RouterLinkActive, RouterOutlet],
  templateUrl: './shell.component.html',
  styleUrl: './shell.component.scss',
})
export class ShellComponent {
  private readonly auth = inject(AuthService);

  readonly appName = 'Bank & Loan Management';
  readonly sidebarOpen = signal(true);
  readonly currentYear = new Date().getFullYear();
  readonly currentRole = this.auth.currentRole;
  readonly roleLabel = () => ROLE_LABELS[this.currentRole()];

  readonly navItems: readonly NavItem[] = [
    {
      label: 'Dashboard',
      icon: 'bi-speedometer2',
      route: '/dashboard',
      roles: [UserRole.LoanOfficer, UserRole.CreditAnalyst, UserRole.LendingManager, UserRole.Admin],
    },
    {
      label: 'Customers',
      icon: 'bi-people',
      route: '/customers',
      roles: [UserRole.LoanOfficer, UserRole.CreditAnalyst, UserRole.LendingManager, UserRole.Admin],
      note: 'Phase 3',
    },
    {
      label: 'Loan offers',
      icon: 'bi-briefcase',
      route: '/loans/offers',
      roles: [UserRole.LendingManager, UserRole.Admin],
      note: 'Phase 3',
    },
    {
      label: 'Applications',
      icon: 'bi-file-earmark-text',
      route: '/loans/applications',
      roles: [UserRole.LoanOfficer, UserRole.CreditAnalyst, UserRole.LendingManager, UserRole.Admin],
      note: 'Phase 5',
    },
    {
      label: 'Repayments',
      icon: 'bi-cash-coin',
      route: '/loans/repayments',
      roles: [UserRole.LoanOfficer, UserRole.LendingManager, UserRole.Admin],
      note: 'Phase 6',
    },
    {
      label: 'Reports',
      icon: 'bi-bar-chart-line',
      route: '/reports',
      roles: [UserRole.LoanOfficer, UserRole.CreditAnalyst, UserRole.LendingManager, UserRole.Admin],
      note: 'Phase 10',
    },
    {
      label: 'Audit log',
      icon: 'bi-shield-check',
      route: '/audit-log',
      roles: [UserRole.LendingManager, UserRole.Admin],
      note: 'Phase 9',
    },
    {
      label: 'Administration',
      icon: 'bi-gear',
      route: '/admin',
      roles: [UserRole.Admin],
      note: 'Phase 2',
    },
  ];

  readonly visibleNavItems = () =>
    this.navItems.filter((item) => this.auth.hasAnyRole(item.roles));

  toggleSidebar(): void {
    this.sidebarOpen.update((value) => !value);
  }

  setRole(role: UserRole): void {
    // Temporary Phase 1 helper so the role-aware menu can be reviewed before
    // real authentication is implemented in Phase 2.
    this.auth.currentRole.set(role);
  }

  protected readonly roles = Object.values(UserRole);
  protected readonly roleLabels = ROLE_LABELS;
}
