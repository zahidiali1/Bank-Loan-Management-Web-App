export type AuditTone = 'success' | 'danger' | 'warning' | 'info' | 'primary' | 'neutral';

export interface AuditActor {
  id: string;
  firstName: string;
  lastName: string;
  fullName: string;
  email: string;
  role: string;
}

export interface AuditLogEntry {
  id: string;
  action: string;
  entityType: string;
  entityId: string | null;
  actor: AuditActor | null;
  oldValues: Record<string, unknown> | null;
  newValues: Record<string, unknown> | null;
  ipAddress: string | null;
  userAgent: string | null;
  createdAt: string;
}

export interface AuditLogFilterOptions {
  actions: string[];
  entityTypes: string[];
}

export interface AuditLogListResponse {
  items: AuditLogEntry[];
  filterOptions: AuditLogFilterOptions;
  pagination: { page: number; limit: number; total: number; pages: number };
}

export interface AuditLogFilters {
  page?: number;
  limit?: number;
  q?: string;
  action?: string;
  entityType?: string;
  actorId?: string;
  from?: string;
  to?: string;
}

export const AUDIT_ACTION_LABELS: Record<string, string> = {
  CREATE: 'Created',
  UPDATE: 'Updated',
  DELETE: 'Deleted',
  STATUS_CHANGE: 'Status changed',
  LOGIN: 'Signed in',
  DISBURSE: 'Disbursed',
  REPAYMENT: 'Repayment recorded',
  SQL_EXECUTE: 'SQL executed',
};

export const AUDIT_ENTITY_LABELS: Record<string, string> = {
  AppUser: 'User account',
  ApplicationComment: 'Application comment',
  Collateral: 'Collateral',
  Customer: 'Customer',
  Loan: 'Loan',
  LoanApplication: 'Loan application',
  LoanOffer: 'Loan offer',
  Repayment: 'Repayment',
  SqlConsole: 'SQL console',
};

export const AUDIT_FIELD_LABELS: Record<string, string> = {
  id: 'ID',
  reference: 'Reference',
  application: 'Application',
  author: 'Author',
  body: 'Comment',
  type: 'Type',
  customer: 'Customer',
  loan: 'Loan',
  loanOffer: 'Loan offer',
  description: 'Description',
  estimatedValue: 'Estimated value',
  currency: 'Currency',
  status: 'Status',
  pledgedAt: 'Pledged date',
  releasedAt: 'Released at',
  externalRef: 'External reference',
  firstName: 'First name',
  lastName: 'Last name',
  email: 'Email',
  phone: 'Phone',
  dateOfBirth: 'Date of birth',
  nationalId: 'National ID',
  addressLine1: 'Address line 1',
  addressLine2: 'Address line 2',
  city: 'City',
  country: 'Country',
  employmentStatus: 'Employment status',
  employerName: 'Employer name',
  monthlyIncome: 'Monthly income',
  monthlyDebts: 'Monthly debts',
  creditScore: 'Credit score',
  notes: 'Notes',
  createdBy: 'Created by',
  createdAt: 'Created at',
  updatedAt: 'Updated at',
  archivedAt: 'Archived at',
  disbursedBy: 'Disbursed by',
  principalAmount: 'Principal amount',
  annualInterestRate: 'Annual interest rate',
  termMonths: 'Term (months)',
  paymentMethod: 'Payment method',
  monthlyPayment: 'Monthly payment',
  totalInterest: 'Total interest',
  totalCost: 'Total cost',
  outstandingPrincipal: 'Outstanding principal',
  outstandingInterest: 'Outstanding interest',
  outstandingFees: 'Outstanding fees',
  disbursedAt: 'Disbursed at',
  nextDueDate: 'Next due date',
  closedAt: 'Closed at',
  submittedBy: 'Submitted by',
  reviewedBy: 'Reviewed by',
  decidedBy: 'Decided by',
  requestedAmount: 'Requested amount',
  requestedTermMonths: 'Requested term (months)',
  purpose: 'Purpose',
  monthlyIncomeSnapshot: 'Monthly income (snapshot)',
  monthlyDebtsSnapshot: 'Monthly debts (snapshot)',
  creditScoreSnapshot: 'Credit score (snapshot)',
  analystRecommendation: 'Analyst recommendation',
  analystScore: 'Analyst score',
  decisionComment: 'Decision comment',
  submittedAt: 'Submitted at',
  reviewedAt: 'Reviewed at',
  decidedAt: 'Decided at',
  name: 'Name',
  slug: 'Slug',
  minAmount: 'Minimum amount',
  maxAmount: 'Maximum amount',
  minTermMonths: 'Minimum term (months)',
  maxTermMonths: 'Maximum term (months)',
  processingFeeRate: 'Processing fee rate',
  processingFeeFixed: 'Fixed processing fee',
  minMonthlyIncome: 'Minimum monthly income',
  maxDebtToIncomeRatio: 'Maximum debt-to-income ratio',
  minCreditScore: 'Minimum credit score',
  minAge: 'Minimum age',
  employmentRequired: 'Employment required',
  collateralRequired: 'Collateral required',
  isActive: 'Active',
  recordedBy: 'Recorded by',
  amount: 'Amount',
  principalAllocated: 'Principal allocated',
  interestAllocated: 'Interest allocated',
  feeAllocated: 'Fees allocated',
  unallocatedAmount: 'Unallocated amount',
  paymentDate: 'Payment date',
  method: 'Method',
  note: 'Note',
  passwordHash: 'Password hash',
  role: 'Role',
  profilePicture: 'Profile picture',
  language: 'Language',
  displayCurrency: 'Display currency',
  notificationChannel: 'Notification channel',
  isTwoFactorEnabled: 'Two-factor enabled',
  passwordResetTokenHash: 'Password reset token hash',
  passwordResetRequestedAt: 'Password reset requested at',
  lastLoginAt: 'Last login',
};

export function auditActionLabel(action: string): string {
  return AUDIT_ACTION_LABELS[action] ?? action;
}

export function auditEntityLabel(entityType: string): string {
  return AUDIT_ENTITY_LABELS[entityType] ?? humanizeIdentifier(entityType);
}

export function auditFieldLabel(field: string): string {
  return AUDIT_FIELD_LABELS[field] ?? humanizeIdentifier(field);
}

export function auditActionTone(action: string): AuditTone {
  switch (action) {
    case 'CREATE':
    case 'DISBURSE':
    case 'REPAYMENT':
      return 'success';
    case 'DELETE':
      return 'danger';
    case 'STATUS_CHANGE':
    case 'SQL_EXECUTE':
      return 'warning';
    case 'UPDATE':
      return 'info';
    case 'LOGIN':
      return 'primary';
    default:
      return 'neutral';
  }
}

export function auditActionIcon(action: string): string {
  switch (action) {
    case 'CREATE':
      return 'bi-plus-circle';
    case 'UPDATE':
      return 'bi-pencil-square';
    case 'DELETE':
      return 'bi-trash';
    case 'STATUS_CHANGE':
      return 'bi-arrow-left-right';
    case 'LOGIN':
      return 'bi-box-arrow-in-right';
    case 'DISBURSE':
      return 'bi-bank';
    case 'REPAYMENT':
      return 'bi-cash-coin';
    case 'SQL_EXECUTE':
      return 'bi-terminal';
    default:
      return 'bi-shield-check';
  }
}

export function auditEntityRoute(entry: AuditLogEntry): string[] | null {
  if (!entry.entityId) {
    return null;
  }
  switch (entry.entityType) {
    case 'Customer':
      return ['/customers', entry.entityId];
    case 'LoanApplication':
      return ['/loans/applications', entry.entityId];
    case 'Loan':
      return ['/loans/loans', entry.entityId];
    default:
      return null;
  }
}

function humanizeIdentifier(value: string): string {
  const spaced = value
    .replace(/[_-]+/g, ' ')
    .replace(/([a-z0-9])([A-Z])/g, '$1 $2')
    .replace(/\s+/g, ' ')
    .trim();
  return spaced ? spaced.charAt(0).toUpperCase() + spaced.slice(1) : value;
}
