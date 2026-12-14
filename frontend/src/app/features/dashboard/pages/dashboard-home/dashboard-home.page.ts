import { Component } from '@angular/core';

interface KpiCard {
  label: string;
  value: string;
  delta: string;
  tone: 'primary' | 'success' | 'warning' | 'danger';
  icon: string;
}

interface ActivityItem {
  title: string;
  meta: string;
  status: string;
  badgeClass: string;
}

@Component({
  selector: 'app-dashboard-home-page',
  templateUrl: './dashboard-home.page.html',
  styleUrl: './dashboard-home.page.scss',
})
export class DashboardHomePage {
  readonly kpis: readonly KpiCard[] = [
    {
      label: 'Total customers',
      value: '1,284',
      delta: 'Demo data',
      tone: 'primary',
      icon: 'bi-people',
    },
    {
      label: 'Active loans',
      value: '312',
      delta: 'Phase 8 wires live KPIs',
      tone: 'success',
      icon: 'bi-cash-stack',
    },
    {
      label: 'Outstanding balance',
      value: 'MAD 48.2M',
      delta: 'Portfolio exposure',
      tone: 'warning',
      icon: 'bi-wallet2',
    },
    {
      label: 'Overdue amount',
      value: 'MAD 2.4M',
      delta: 'Aging buckets in Phase 8',
      tone: 'danger',
      icon: 'bi-exclamation-triangle',
    },
  ];

  readonly recentActivity: readonly ActivityItem[] = [
    {
      title: 'Application #LA-1042 submitted',
      meta: 'Loan Officer · 10 min ago',
      status: 'Submitted',
      badgeClass: 'text-bg-primary',
    },
    {
      title: 'Loan #LN-0881 approved',
      meta: 'Lending Manager · 45 min ago',
      status: 'Approved',
      badgeClass: 'text-bg-success',
    },
    {
      title: 'Repayment received for LN-0764',
      meta: 'MAD 4,200 · 2 hours ago',
      status: 'Received',
      badgeClass: 'text-bg-info',
    },
    {
      title: 'Installment overdue for LN-0690',
      meta: '31-60 days bucket · today',
      status: 'Overdue',
      badgeClass: 'text-bg-warning',
    },
  ];
}
