import { LoanOfferType } from './loan-offer.model';

export interface DashboardKpis {
  totalCustomers: number;
  activeCustomers: number;
  activeLoans: number;
  overdueLoans: number;
  outstandingBalance: string;
  overdueAmount: string;
}

export interface DashboardLoanMixEntry {
  type: LoanOfferType;
  count: number;
}

export interface DashboardCharts {
  year: number;
  monthlyDisbursements: string[];
  repayments: string[];
  overdue: string[];
  loanMix: DashboardLoanMixEntry[];
}

export type DashboardActivityType =
  | 'APPLICATION_SUBMITTED'
  | 'APPLICATION_APPROVED'
  | 'APPLICATION_REJECTED'
  | 'LOAN_DISBURSED'
  | 'REPAYMENT_RECORDED'
  | 'INSTALLMENT_OVERDUE';

export type DashboardActivityEntityType = 'Loan' | 'LoanApplication';

export interface DashboardActivityItem {
  id: string;
  type: DashboardActivityType;
  reference: string;
  loanReference?: string;
  installmentNumber?: number;
  dueDate?: string;
  customerName: string | null;
  actorName: string | null;
  actorRole: string | null;
  amount: string;
  currency: string;
  relatedEntityType: DashboardActivityEntityType;
  relatedEntityId: string;
  occurredAt: string;
}

export interface DashboardOverview {
  asOf: string;
  currency: string;
  kpis: DashboardKpis;
  charts: DashboardCharts;
  recentActivity: DashboardActivityItem[];
}
