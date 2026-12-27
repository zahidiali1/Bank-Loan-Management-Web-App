import { UserSummary } from './loan-application.model';

export type LoanStatus = 'ACTIVE' | 'CLOSED' | 'OVERDUE' | 'DEFAULTED';
export type InstallmentStatus = 'PENDING' | 'PARTIAL' | 'PAID' | 'OVERDUE';
export type RepaymentMethod = 'CASH' | 'BANK_TRANSFER' | 'CARD' | 'CHECK' | 'MOBILE_MONEY';

export const LOAN_STATUSES: readonly LoanStatus[] = ['ACTIVE', 'OVERDUE', 'DEFAULTED', 'CLOSED'];

export const LOAN_STATUS_LABELS: Record<LoanStatus, string> = {
  ACTIVE: 'Active',
  CLOSED: 'Closed',
  OVERDUE: 'Overdue',
  DEFAULTED: 'Defaulted',
};

export const LOAN_STATUS_BADGE: Record<LoanStatus, string> = {
  ACTIVE: 'text-bg-success',
  CLOSED: 'text-bg-secondary',
  OVERDUE: 'text-bg-warning',
  DEFAULTED: 'text-bg-danger',
};

export const INSTALLMENT_STATUS_LABELS: Record<InstallmentStatus, string> = {
  PENDING: 'Pending',
  PARTIAL: 'Partial',
  PAID: 'Paid',
  OVERDUE: 'Overdue',
};

export const INSTALLMENT_STATUS_BADGE: Record<InstallmentStatus, string> = {
  PENDING: 'text-bg-secondary',
  PARTIAL: 'text-bg-info',
  PAID: 'text-bg-success',
  OVERDUE: 'text-bg-danger',
};

export const REPAYMENT_METHODS: readonly RepaymentMethod[] = [
  'CASH',
  'BANK_TRANSFER',
  'CARD',
  'CHECK',
  'MOBILE_MONEY',
];

export const REPAYMENT_METHOD_LABELS: Record<RepaymentMethod, string> = {
  CASH: 'Cash',
  BANK_TRANSFER: 'Bank transfer',
  CARD: 'Card',
  CHECK: 'Check',
  MOBILE_MONEY: 'Mobile money',
};

export interface LoanCustomerBrief {
  id: string;
  firstName: string;
  lastName: string;
  fullName: string;
  nationalId: string;
  email: string | null;
  phone: string | null;
  country: string;
  status: string;
}

export interface LoanOfferBrief {
  id: string;
  name: string;
  type: string;
  currency?: string;
}

export interface LoanApplicationBrief {
  id: string;
  reference: string;
  status: string;
  purpose: string;
  requestedAmount: string;
  requestedTermMonths: number;
  currency: string;
}

export interface LoanSummary {
  id: string;
  reference: string;
  status: LoanStatus;
  currency: string;
  principalAmount: string;
  annualInterestRate: string;
  termMonths: number;
  monthlyPayment: string;
  totalInterest: string;
  totalCost: string;
  outstandingPrincipal: string;
  outstandingInterest: string;
  outstandingFees: string;
  disbursedAt: string;
  nextDueDate: string | null;
  closedAt: string | null;
  createdAt: string;
  updatedAt: string;
  customer: LoanCustomerBrief | null;
  loanOffer: LoanOfferBrief | null;
  application: LoanApplicationBrief | null;
  disbursedBy: UserSummary | null;
}

export interface LoanInstallment {
  id: string;
  sequenceNumber: number;
  dueDate: string;
  principalDue: string;
  interestDue: string;
  feeDue: string;
  totalDue: string;
  principalPaid: string;
  interestPaid: string;
  feePaid: string;
  remainingDue: string;
  remainingBalance: string;
  status: InstallmentStatus;
  paidAt: string | null;
  daysOverdue: number;
}

export interface LoanCollateral {
  id: string;
  type: string;
  description: string;
  estimatedValue: string;
  currency: string;
  status: string;
  pledgedAt: string;
  releasedAt: string | null;
  createdAt: string;
  updatedAt: string;
}

export interface LoanCustomerBriefLink {
  id: string;
  fullName: string;
}

export interface RepaymentLoanBrief {
  id: string;
  reference: string;
  currency: string;
  customer: LoanCustomerBriefLink | null;
}

export interface RepaymentSummary {
  id: string;
  reference: string;
  amount: string;
  principalAllocated: string;
  interestAllocated: string;
  feeAllocated: string;
  unallocatedAmount: string;
  paymentDate: string;
  method: RepaymentMethod;
  note: string | null;
  recordedBy: UserSummary | null;
  createdAt: string;
  loan: RepaymentLoanBrief | null;
}

export interface RepaymentAllocation {
  id: string;
  installmentId: string | null;
  sequenceNumber: number | null;
  dueDate: string | null;
  principalAmount: string;
  interestAmount: string;
  feeAmount: string;
}

export interface RepaymentDetail extends RepaymentSummary {
  allocations: RepaymentAllocation[];
}

export interface LoanPermissions {
  canRecordRepayment: boolean;
}

export interface LoanDetail extends LoanSummary {
  paymentMethod: string;
  installments: LoanInstallment[];
  collaterals: LoanCollateral[];
  repayments: RepaymentSummary[];
  permissions: LoanPermissions;
}

export interface RepaymentPayload {
  amount: string;
  method: RepaymentMethod;
  paymentDate?: string;
  note?: string;
}

export interface RecordRepaymentResponse {
  repayment: RepaymentDetail;
  loan: LoanDetail;
}
