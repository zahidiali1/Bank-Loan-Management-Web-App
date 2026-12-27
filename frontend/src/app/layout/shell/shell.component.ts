import { NgClass } from '@angular/common';
import { Component, inject, signal } from '@angular/core';
import { Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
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
  private readonly router = inject(Router);

  readonly appName = 'Bank & Loan Management';
  readonly sidebarOpen = signal(true);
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

  readonly navItems: readonly NavItem[] = [
    { label: 'Dashboard', icon: 'bi-speedometer2', route: '/dashboard', roles: [UserRole.LoanOfficer, UserRole.CreditAnalyst, UserRole.LendingManager, UserRole.Admin] },
    { label: 'Customers', icon: 'bi-people', route: '/customers', roles: [UserRole.LoanOfficer, UserRole.CreditAnalyst, UserRole.LendingManager, UserRole.Admin] },
    { label: 'Loan offers', icon: 'bi-briefcase', route: '/loans/offers', roles: [UserRole.LendingManager, UserRole.Admin] },
    { label: 'Loan simulator', icon: 'bi-calculator', route: '/loans/simulator', roles: [UserRole.LoanOfficer, UserRole.CreditAnalyst, UserRole.LendingManager, UserRole.Admin] },
    { label: 'Applications', icon: 'bi-file-earmark-text', route: '/loans/applications', roles: [UserRole.LoanOfficer, UserRole.CreditAnalyst, UserRole.LendingManager, UserRole.Admin] },
    { label: 'Loans', icon: 'bi-bank', route: '/loans/loans', roles: [UserRole.LoanOfficer, UserRole.CreditAnalyst, UserRole.LendingManager, UserRole.Admin] },
    { label: 'Repayments', icon: 'bi-cash-coin', route: '/loans/repayments', roles: [UserRole.LoanOfficer, UserRole.LendingManager, UserRole.Admin] },
    { label: 'Reports', icon: 'bi-bar-chart-line', route: '/reports', roles: [UserRole.LoanOfficer, UserRole.CreditAnalyst, UserRole.LendingManager, UserRole.Admin], note: 'Phase 10' },
    { label: 'Audit log', icon: 'bi-shield-check', route: '/audit-log', roles: [UserRole.LendingManager, UserRole.Admin], note: 'Phase 9' },
    { label: 'Administration', icon: 'bi-gear', route: '/admin', roles: [UserRole.Admin] },
  ];

  readonly visibleNavItems = () => this.navItems.filter((item) => this.auth.hasAnyRole(item.roles));

  toggleSidebar(): void {
    this.sidebarOpen.update((value) => !value);
  }

  logout(): void {
    this.auth.logout().subscribe(() => {
      void this.router.navigate(['/login']);
    });
  }
}
