import { Component, computed, inject, signal } from '@angular/core';
import { RouterLink } from '@angular/router';
import {
  ArcElement,
  BarController,
  BarElement,
  CategoryScale,
  ChartData,
  ChartOptions,
  DoughnutController,
  Legend,
  LineController,
  LineElement,
  LinearScale,
  PointElement,
  Tooltip,
} from 'chart.js';
import { BaseChartDirective, NG_CHARTS_CONFIGURATION } from 'ng2-charts';
import { DashboardService } from '../../../../core/api/dashboard.service';
import { I18nService } from '../../../../core/i18n/i18n.service';
import { TranslatePipe } from '../../../../core/i18n/translate.pipe';
import {
  DashboardActivityItem,
  DashboardActivityType,
  DashboardOverview,
} from '../../../../core/models/dashboard.model';
import { LOAN_OFFER_TYPE_LABELS } from '../../../../core/models/loan-offer.model';
import { ROLE_LABELS, UserRole } from '../../../../core/models/role';
import { DisplayCurrencyService } from '../../../../core/services/display-currency.service';

interface KpiCard {
  label: string;
  value: string;
  delta: string;
  deltaParams?: Record<string, string | number>;
  tone: 'primary' | 'success' | 'warning' | 'danger';
  icon: string;
}

interface ActivityView {
  id: string;
  title: string;
  customer: string | null;
  amount: string;
  actorRole: string | null;
  time: string;
  status: string;
  badgeClass: string;
  tone: 'primary' | 'success' | 'warning' | 'danger' | 'info';
  icon: string;
  link: string | null;
}

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];

const ACTIVITY_META: Record<
  DashboardActivityType,
  { status: string; badgeClass: string; tone: ActivityView['tone']; icon: string }
> = {
  APPLICATION_SUBMITTED: {
    status: 'Submitted',
    badgeClass: 'text-bg-primary',
    tone: 'primary',
    icon: 'bi-file-earmark-text',
  },
  APPLICATION_APPROVED: {
    status: 'Approved',
    badgeClass: 'text-bg-success',
    tone: 'success',
    icon: 'bi-check2-circle',
  },
  APPLICATION_REJECTED: {
    status: 'Rejected',
    badgeClass: 'text-bg-danger',
    tone: 'danger',
    icon: 'bi-x-circle',
  },
  LOAN_DISBURSED: {
    status: 'Disbursed',
    badgeClass: 'text-bg-primary',
    tone: 'primary',
    icon: 'bi-cash-coin',
  },
  REPAYMENT_RECORDED: {
    status: 'Received',
    badgeClass: 'text-bg-info',
    tone: 'info',
    icon: 'bi-arrow-down-circle',
  },
  INSTALLMENT_OVERDUE: {
    status: 'Overdue',
    badgeClass: 'text-bg-warning',
    tone: 'warning',
    icon: 'bi-exclamation-triangle',
  },
};

@Component({
  selector: 'app-dashboard-home-page',
  imports: [BaseChartDirective, RouterLink, TranslatePipe],
  providers: [
    {
      provide: NG_CHARTS_CONFIGURATION,
      useValue: {
        registerables: [
          BarController,
          DoughnutController,
          LineController,
          CategoryScale,
          LinearScale,
          BarElement,
          ArcElement,
          PointElement,
          LineElement,
          Tooltip,
          Legend,
        ],
      },
    },
  ],
  templateUrl: './dashboard-home.page.html',
  styleUrl: './dashboard-home.page.scss',
})
export class DashboardHomePage {
  private readonly dashboard = inject(DashboardService);
  private readonly displayCurrency = inject(DisplayCurrencyService);
  private readonly i18n = inject(I18nService);

  readonly data = signal<DashboardOverview | null>(null);
  readonly loading = signal(false);
  readonly error = signal<string | null>(null);

  readonly captionCurrency = computed(() => this.convertFromMad(0).code);

  readonly kpiCards = computed<KpiCard[]>(() => {
    const kpis = this.data()?.kpis;
    if (!kpis) {
      return [];
    }
    return [
      {
        label: 'Total customers',
        value: this.formatNumber(kpis.totalCustomers, {}),
        delta: '{count} active',
        deltaParams: { count: kpis.activeCustomers },
        tone: 'primary',
        icon: 'bi-people',
      },
      {
        label: 'Active loans',
        value: this.formatNumber(kpis.activeLoans, {}),
        delta: '{count} overdue',
        deltaParams: { count: kpis.overdueLoans },
        tone: 'success',
        icon: 'bi-cash-stack',
      },
      {
        label: 'Outstanding balance',
        value: this.formatKpiAmount(kpis.outstandingBalance),
        delta: 'Principal, interest and fees',
        tone: 'warning',
        icon: 'bi-wallet2',
      },
      {
        label: 'Overdue amount',
        value: this.formatKpiAmount(kpis.overdueAmount),
        delta: 'Past due installments',
        tone: 'danger',
        icon: 'bi-exclamation-triangle',
      },
    ];
  });

  readonly monthLabels = computed<string[]>(() => {
    try {
      const formatter = new Intl.DateTimeFormat(this.i18n.language(), { month: 'short', timeZone: 'UTC' });
      return Array.from({ length: 12 }, (_, index) => formatter.format(new Date(Date.UTC(2021, index, 15))));
    } catch {
      return MONTHS;
    }
  });

  readonly hasDisbursements = computed(() => this.hasPositive(this.data()?.charts.monthlyDisbursements));
  readonly hasRepaymentActivity = computed(() => {
    const charts = this.data()?.charts;
    return charts ? this.hasPositive(charts.repayments) || this.hasPositive(charts.overdue) : false;
  });
  readonly hasLoanMix = computed(() => (this.data()?.charts.loanMix ?? []).some((entry) => entry.count > 0));
  readonly hasActivity = computed(() => (this.data()?.recentActivity.length ?? 0) > 0);

  readonly disbursementsChartData = computed<ChartData<'bar'>>(() => {
    const charts = this.data()?.charts;
    return {
      labels: this.monthLabels(),
      datasets: [
        {
          label: this.i18n.t('Disbursed'),
          data: this.convertSeries(charts?.monthlyDisbursements ?? []),
          backgroundColor: '#1d4e89',
          hoverBackgroundColor: '#16324f',
          borderRadius: 6,
          maxBarThickness: 28,
        },
      ],
    };
  });

  readonly disbursementsChartOptions: ChartOptions<'bar'> = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      legend: { display: false },
      tooltip: {
        callbacks: {
          label: (context) =>
            ` ${this.i18n.t('Disbursed')}: ${this.formatChartAmount(context.parsed.y ?? 0)}`,
        },
      },
    },
    scales: {
      x: {
        grid: { display: false },
        ticks: { color: '#6c7f92' },
      },
      y: {
        beginAtZero: true,
        grid: { color: '#e7edf3' },
        border: { display: false },
        ticks: {
          color: '#6c7f92',
          callback: (value) => this.formatAxisAmount(Number(value)),
        },
      },
    },
  };

  readonly loanMixChartData = computed<ChartData<'doughnut'>>(() => {
    const mix = this.data()?.charts.loanMix ?? [];
    return {
      labels: mix.map((entry) => this.i18n.t(LOAN_OFFER_TYPE_LABELS[entry.type] ?? entry.type)),
      datasets: [
        {
          label: this.i18n.t('Active loans'),
          data: mix.map((entry) => entry.count),
          backgroundColor: ['#1d4e89', '#2f7fb8', '#e0a43b', '#1f7a5a'],
          hoverBackgroundColor: ['#16324f', '#246594', '#c78c26', '#175f46'],
          borderColor: '#ffffff',
          borderWidth: 2,
          hoverOffset: 6,
        },
      ],
    };
  });

  readonly loanMixChartOptions: ChartOptions<'doughnut'> = {
    responsive: true,
    maintainAspectRatio: false,
    cutout: '62%',
    plugins: {
      legend: {
        position: 'bottom',
        labels: {
          color: '#5f7285',
          usePointStyle: true,
          pointStyle: 'circle',
          boxWidth: 8,
          boxHeight: 8,
          padding: 14,
        },
      },
      tooltip: {
        callbacks: {
          label: (context) => {
            const value = context.parsed;
            const data = context.dataset.data as number[];
            const total = data.reduce((sum, item) => sum + item, 0);
            const share = total > 0 ? ((value / total) * 100).toFixed(1) : '0.0';
            return ` ${String(context.label ?? '')}: ${value} ${this.i18n.t('loans')} (${share}%)`;
          },
        },
      },
    },
  };

  readonly repaymentChartData = computed<ChartData<'line'>>(() => {
    const charts = this.data()?.charts;
    return {
      labels: this.monthLabels(),
      datasets: [
        {
          label: this.i18n.t('Repaid'),
          data: this.convertSeries(charts?.repayments ?? []),
          borderColor: '#1f7a5a',
          backgroundColor: 'rgba(31, 122, 90, 0.12)',
          pointBackgroundColor: '#1f7a5a',
          pointRadius: 3,
          borderWidth: 2.5,
          tension: 0.35,
          fill: false,
        },
        {
          label: this.i18n.t('Overdue'),
          data: this.convertSeries(charts?.overdue ?? []),
          borderColor: '#b54a3c',
          backgroundColor: 'rgba(181, 74, 60, 0.12)',
          pointBackgroundColor: '#b54a3c',
          pointRadius: 3,
          borderWidth: 2.5,
          borderDash: [5, 4],
          tension: 0.35,
          fill: false,
        },
      ],
    };
  });

  readonly repaymentChartOptions: ChartOptions<'line'> = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      legend: {
        position: 'bottom',
        labels: {
          color: '#5f7285',
          usePointStyle: true,
          pointStyle: 'circle',
          boxWidth: 8,
          boxHeight: 8,
          padding: 14,
        },
      },
      tooltip: {
        callbacks: {
          label: (context) =>
            ` ${String(context.dataset.label ?? '')}: ${this.formatChartAmount(context.parsed.y ?? 0)}`,
        },
      },
    },
    scales: {
      x: {
        grid: { display: false },
        ticks: { color: '#6c7f92' },
      },
      y: {
        beginAtZero: true,
        grid: { color: '#e7edf3' },
        border: { display: false },
        ticks: {
          color: '#6c7f92',
          callback: (value) => this.formatAxisAmount(Number(value)),
        },
      },
    },
  };

  readonly activityItems = computed<ActivityView[]>(() => {
    const overview = this.data();
    if (!overview) {
      return [];
    }
    const formatter = this.activityDateFormatter();
    const dayFormatter = this.activityDayFormatter();
    return overview.recentActivity.map((item) => this.toActivityView(item, formatter, dayFormatter));
  });

  constructor() {
    this.load();
  }

  load(): void {
    this.loading.set(true);
    this.error.set(null);
    this.dashboard.overview().subscribe({
      next: (overview) => {
        this.data.set(overview);
        this.loading.set(false);
      },
      error: (err) => {
        this.error.set(err?.error?.message ?? 'Failed to load dashboard.');
        this.loading.set(false);
      },
    });
  }

  private toActivityView(
    item: DashboardActivityItem,
    formatter: Intl.DateTimeFormat,
    dayFormatter: Intl.DateTimeFormat,
  ): ActivityView {
    const meta = ACTIVITY_META[item.type] ?? {
      status: item.type,
      badgeClass: 'text-bg-secondary',
      tone: 'info' as const,
      icon: 'bi-activity',
    };
    const time =
      item.type === 'INSTALLMENT_OVERDUE' && item.dueDate
        ? this.formatDueDate(item.dueDate, dayFormatter)
        : this.formatActivityTime(item.occurredAt, formatter);
    return {
      id: item.id,
      title: this.activityTitle(item),
      customer: item.customerName,
      amount: this.displayCurrency.format(item.amount, item.currency),
      actorRole: item.actorRole
        ? this.i18n.t(ROLE_LABELS[item.actorRole as UserRole] ?? item.actorRole)
        : null,
      time,
      status: meta.status,
      badgeClass: meta.badgeClass,
      tone: meta.tone,
      icon: meta.icon,
      link: this.activityLink(item),
    };
  }

  private activityTitle(item: DashboardActivityItem): string {
    switch (item.type) {
      case 'APPLICATION_SUBMITTED':
        return this.i18n.t('Application {reference} submitted', { reference: item.reference });
      case 'APPLICATION_APPROVED':
        return this.i18n.t('Application {reference} approved', { reference: item.reference });
      case 'APPLICATION_REJECTED':
        return this.i18n.t('Application {reference} rejected', { reference: item.reference });
      case 'LOAN_DISBURSED':
        return this.i18n.t('Loan {reference} disbursed', { reference: item.reference });
      case 'REPAYMENT_RECORDED':
        return this.i18n.t('Repayment received for {reference}', {
          reference: item.loanReference ?? item.reference,
        });
      case 'INSTALLMENT_OVERDUE':
        return this.i18n.t('Installment {number} overdue for {reference}', {
          number: item.installmentNumber ?? '',
          reference: item.reference,
        });
      default:
        return item.reference;
    }
  }

  private activityLink(item: DashboardActivityItem): string | null {
    if (!item.relatedEntityId) {
      return null;
    }
    return item.relatedEntityType === 'LoanApplication'
      ? `/loans/applications/${item.relatedEntityId}`
      : `/loans/loans/${item.relatedEntityId}`;
  }

  private activityDateFormatter(): Intl.DateTimeFormat {
    const options: Intl.DateTimeFormatOptions = {
      month: 'short',
      day: 'numeric',
      hour: '2-digit',
      minute: '2-digit',
    };
    try {
      return new Intl.DateTimeFormat(this.i18n.language(), options);
    } catch {
      return new Intl.DateTimeFormat('en', options);
    }
  }

  private activityDayFormatter(): Intl.DateTimeFormat {
    const options: Intl.DateTimeFormatOptions = { month: 'short', day: 'numeric', timeZone: 'UTC' };
    try {
      return new Intl.DateTimeFormat(this.i18n.language(), options);
    } catch {
      return new Intl.DateTimeFormat('en', options);
    }
  }

  private formatActivityTime(iso: string, formatter: Intl.DateTimeFormat): string {
    const date = new Date(iso);
    if (Number.isNaN(date.getTime())) {
      return iso;
    }
    try {
      return formatter.format(date);
    } catch {
      return iso;
    }
  }

  private formatDueDate(date: string, formatter: Intl.DateTimeFormat): string {
    const parsed = new Date(`${date}T00:00:00Z`);
    if (Number.isNaN(parsed.getTime())) {
      return date;
    }
    try {
      return formatter.format(parsed);
    } catch {
      return date;
    }
  }

  private formatKpiAmount(raw: string): string {
    const value = Number(raw);
    const converted = this.convertFromMad(Number.isFinite(value) ? value : 0);
    return `${this.formatNumber(converted.value, { notation: 'compact', maximumFractionDigits: 2 })} ${converted.code}`;
  }

  private formatNumber(value: number, options: Intl.NumberFormatOptions): string {
    try {
      return new Intl.NumberFormat(this.i18n.language(), options).format(value);
    } catch {
      return new Intl.NumberFormat('en', options).format(value);
    }
  }

  private hasPositive(series?: readonly string[]): boolean {
    return (series ?? []).some((raw) => Number(raw) > 0);
  }

  private convertSeries(series: readonly string[]): number[] {
    return series.map((raw) => {
      const value = Number(raw);
      const converted = this.convertFromMad(Number.isFinite(value) ? value : 0);
      return Math.round(converted.value * 100) / 100;
    });
  }

  private convertFromMad(value: number): { value: number; code: string } {
    const target = this.displayCurrency.displayCurrency();
    const converted = this.displayCurrency.convert(value, 'MAD', target);
    if (converted === null) {
      return { value, code: 'MAD' };
    }
    return { value: converted, code: target };
  }

  private formatChartAmount(value: number): string {
    const converted = this.convertFromMad(value);
    const formatted = this.formatNumber(converted.value, { maximumFractionDigits: 2 });
    return `${formatted} ${converted.code}`;
  }

  private formatAxisAmount(value: number): string {
    const converted = this.convertFromMad(value);
    return `${this.formatNumber(converted.value, { notation: 'compact', maximumFractionDigits: 1 })} ${converted.code}`;
  }
}
