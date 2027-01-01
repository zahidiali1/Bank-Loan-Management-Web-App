import { Component } from '@angular/core';
import { RouterLink } from '@angular/router';
import { TranslatePipe } from '../../../../core/i18n/translate.pipe';

interface AdminTool {
  title: string;
  description: string;
  icon: string;
  status: string;
  statusClass: string;
  route: string;
  actionLabel: string;
}

@Component({
  selector: 'app-admin-home-page',
  imports: [RouterLink, TranslatePipe],
  templateUrl: './admin-home.page.html',
  styleUrl: './admin-home.page.scss',
})
export class AdminHomePage {
  readonly tools: readonly AdminTool[] = [
    {
      title: 'User accounts & roles',
      description:
        'Create, activate, deactivate and update staff accounts, and assign each user a role.',
      icon: 'bi-person-gear',
      status: 'Available',
      statusClass: 'text-bg-success',
      route: '/admin/users',
      actionLabel: 'Open user accounts',
    },
    {
      title: 'Loan data management',
      description:
        'Browse and edit every live database table with buttons, export records as CSV, or run SQL directly — the same data as pgAdmin.',
      icon: 'bi-database-gear',
      status: 'Available',
      statusClass: 'text-bg-success',
      route: '/admin/data',
      actionLabel: 'Open loan data',
    },
    {
      title: 'Audit log',
      description:
        'Review who changed what and when across customers, applications, loans and repayments.',
      icon: 'bi-shield-check',
      status: 'Available',
      statusClass: 'text-bg-success',
      route: '/audit-log',
      actionLabel: 'Open audit log',
    },
  ];
}
