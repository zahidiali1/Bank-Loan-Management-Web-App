import { Component } from '@angular/core';
import { RouterLink } from '@angular/router';
import { TranslatePipe } from '../../../../core/i18n/translate.pipe';

interface AdminTool {
  title: string;
  description: string;
  icon: string;
  status: string;
  statusClass: string;
  route?: string;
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
      status: 'Not built yet',
      statusClass: 'text-bg-secondary',
    },
    {
      title: 'Loan data management',
      description:
        'Button-driven workspace to add, edit, archive and export loan database records without SQL or hardcoded data.',
      icon: 'bi-database-gear',
      status: 'Planned for the final phase',
      statusClass: 'text-bg-info',
    },
    {
      title: 'Audit log',
      description:
        'Review who changed what and when across customers, applications, loans and repayments.',
      icon: 'bi-shield-check',
      status: 'Available',
      statusClass: 'text-bg-success',
      route: '/audit-log',
    },
  ];
}
