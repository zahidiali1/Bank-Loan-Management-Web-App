import { DashboardKpis } from './dashboard.model';

export type ReportType = 'customers' | 'loans' | 'repayments';
export type ReportFormat = 'csv' | 'pdf';

export interface ReportOverview {
  generatedAt: string;
  currency: string;
  kpis: DashboardKpis;
  customers: {
    total: number;
    active: number;
    archived: number;
  };
  loans: {
    total: number;
    active: number;
    closed: number;
    overdue: number;
    defaulted: number;
  };
  repayments: {
    total: number;
  };
}

export interface ReportExportFilters {
  status?: string;
  from?: string;
  to?: string;
}

export interface CustomerImportResult {
  message: string;
  imported: number;
}

export interface CustomerImportRowError {
  row: number;
  field: string;
  message: string;
}
