import { Component, computed, inject } from '@angular/core';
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
import { I18nService } from '../../../../core/i18n/i18n.service';
import { TranslatePipe } from '../../../../core/i18n/translate.pipe';
import { DisplayCurrencyService } from '../../../../core/services/display-currency.service';

interface KpiCard {
  label: string;
  value: string;
  amount?: number;
  currency?: string;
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

const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
const compactNumber = new Intl.NumberFormat('en', { notation: 'compact', maximumFractionDigits: 1 });

@Component({
  selector: 'app-dashboard-home-page',
  imports: [BaseChartDirective, TranslatePipe],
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
  private readonly displayCurrency = inject(DisplayCurrencyService);
  private readonly i18n = inject(I18nService);

  readonly captionCurrency = computed(() => this.convertFromMad(0).code);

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
      value: '',
      amount: 48200000,
      currency: 'MAD',
      delta: 'Portfolio exposure',
      tone: 'warning',
      icon: 'bi-wallet2',
    },
    {
      label: 'Overdue amount',
      value: '',
      amount: 2400000,
      currency: 'MAD',
      delta: 'Aging buckets in Phase 8',
      tone: 'danger',
      icon: 'bi-exclamation-triangle',
    },
  ];

  readonly disbursementsChartData: ChartData<'bar'> = {
    labels: MONTHS,
    datasets: [
      {
        label: 'Disbursed',
        data: [
          2100000, 2400000, 2200000, 2800000, 3000000, 2700000, 3300000, 3600000, 3100000, 3400000,
          3800000, 4100000,
        ],
        backgroundColor: '#1d4e89',
        hoverBackgroundColor: '#16324f',
        borderRadius: 6,
        maxBarThickness: 28,
      },
    ],
  };

  readonly disbursementsChartOptions: ChartOptions<'bar'> = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: {
      legend: { display: false },
      tooltip: {
        callbacks: {
          label: (context) => ` ${this.i18n.t('Disbursed')}: ${this.formatChartAmount(context.parsed.y ?? 0)}`,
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

  readonly loanMixChartData: ChartData<'doughnut'> = {
    labels: ['Personal', 'Auto', 'Mortgage', 'Business'],
    datasets: [
      {
        label: 'Active loans',
        data: [142, 78, 61, 31],
        backgroundColor: ['#1d4e89', '#2f7fb8', '#e0a43b', '#1f7a5a'],
        hoverBackgroundColor: ['#16324f', '#246594', '#c78c26', '#175f46'],
        borderColor: '#ffffff',
        borderWidth: 2,
        hoverOffset: 6,
      },
    ],
  };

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
            return ` ${this.i18n.t(String(context.label ?? ''))}: ${value} ${this.i18n.t('loans')} (${share}%)`;
          },
        },
      },
    },
  };

  readonly repaymentChartData: ChartData<'line'> = {
    labels: MONTHS,
    datasets: [
      {
        label: 'Repaid',
        data: [
          2000000, 2200000, 2100000, 2500000, 2600000, 2700000, 2900000, 3000000, 3100000, 3200000,
          3400000, 3500000,
        ],
        borderColor: '#1f7a5a',
        backgroundColor: 'rgba(31, 122, 90, 0.12)',
        pointBackgroundColor: '#1f7a5a',
        pointRadius: 3,
        borderWidth: 2.5,
        tension: 0.35,
        fill: false,
      },
      {
        label: 'Overdue',
        data: [
          380000, 420000, 360000, 510000, 430000, 560000, 490000, 610000, 520000, 470000, 540000, 420000,
        ],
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
          label: (context) => ` ${this.i18n.t(String(context.dataset.label ?? ''))}: ${this.formatChartAmount(context.parsed.y ?? 0)}`,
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

  kpiValue(kpi: KpiCard): string {
    if (kpi.amount === undefined || !kpi.currency) {
      return kpi.value;
    }
    const converted = this.convertFromMad(kpi.amount);
    return `${compactNumber.format(converted.value)} ${converted.code}`;
  }

  private convertFromMad(amount: number): { value: number; code: string } {
    const converted = this.displayCurrency.convert(amount, 'MAD');
    if (converted === null) {
      return { value: amount, code: 'MAD' };
    }
    return { value: converted, code: this.displayCurrency.displayCurrency() };
  }

  private formatChartAmount(value: number): string {
    const converted = this.convertFromMad(value);
    return `${converted.value.toLocaleString('en-US', { maximumFractionDigits: 2 })} ${converted.code}`;
  }

  private formatAxisAmount(value: number): string {
    const converted = this.convertFromMad(value);
    return `${compactNumber.format(converted.value)} ${converted.code}`;
  }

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
