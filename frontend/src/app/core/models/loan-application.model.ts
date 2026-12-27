import { LoanSummary } from './loan.model';
import { EligibilityReason, LoanCalculation } from './loan-simulation.model';

export type LoanApplicationStatus =
  | 'DRAFT'
  | 'SUBMITTED'
  | 'UNDER_REVIEW'
  | 'APPROVED'
  | 'REJECTED'
  | 'DISBURSED';
export type AnalystRecommendation = 'APPROVE' | 'REJECT';
export type ApplicationCommentType = 'COMMENT' | 'RECOMMENDATION' | 'DECISION';
export type CollateralType = 'PROPERTY' | 'VEHICLE' | 'DEPOSIT' | 'EQUIPMENT';
export type CollateralStatus = 'PLEDGED' | 'RELEASED' | 'SEIZED';

export const LOAN_APPLICATION_STATUSES: readonly LoanApplicationStatus[] = [
  'DRAFT',
  'SUBMITTED',
  'UNDER_REVIEW',
  'APPROVED',
  'REJECTED',
  'DISBURSED',
];

export const LOAN_APPLICATION_STATUS_LABELS: Record<LoanApplicationStatus, string> = {
  DRAFT: 'Draft',
  SUBMITTED: 'Submitted',
  UNDER_REVIEW: 'Under review',
  APPROVED: 'Approved',
  REJECTED: 'Rejected',
  DISBURSED: 'Disbursed',
};

export const LOAN_APPLICATION_STATUS_BADGE: Record<LoanApplicationStatus, string> = {
  DRAFT: 'text-bg-secondary',
  SUBMITTED: 'text-bg-info',
  UNDER_REVIEW: 'text-bg-warning',
  APPROVED: 'text-bg-success',
  REJECTED: 'text-bg-danger',
  DISBURSED: 'text-bg-primary',
};

export const COMMENT_TYPE_LABELS: Record<ApplicationCommentType, string> = {
  COMMENT: 'Comment',
  RECOMMENDATION: 'Recommendation',
  DECISION: 'Decision',
};

export const COMMENT_TYPE_BADGE: Record<ApplicationCommentType, string> = {
  COMMENT: 'text-bg-secondary',
  RECOMMENDATION: 'text-bg-info',
  DECISION: 'text-bg-primary',
};

export const COLLATERAL_TYPES: readonly CollateralType[] = ['PROPERTY', 'VEHICLE', 'DEPOSIT', 'EQUIPMENT'];
export const COLLATERAL_STATUSES: readonly CollateralStatus[] = ['PLEDGED', 'RELEASED', 'SEIZED'];

export const COLLATERAL_STATUS_BADGE: Record<CollateralStatus, string> = {
  PLEDGED: 'text-bg-info',
  RELEASED: 'text-bg-secondary',
  SEIZED: 'text-bg-danger',
};

export interface UserSummary {
  id: string;
  firstName: string;
  lastName: string;
  fullName: string;
  email: string;
  role: string;
}

export interface CustomerSummary {
  id: string;
  firstName: string;
  lastName: string;
  fullName: string;
  nationalId: string;
  country: string;
  status: string;
}

export interface OfferSummary {
  id: string;
  name: string;
  type: string;
  currency: string;
  annualInterestRate: string;
  minAmount: string;
  maxAmount: string;
  minTermMonths: number;
  maxTermMonths: number;
  collateralRequired: boolean;
  isActive: boolean;
}

export interface LoanApplicationSummary {
  id: string;
  reference: string;
  status: LoanApplicationStatus;
  customer: CustomerSummary | null;
  loanOffer: OfferSummary | null;
  requestedAmount: string;
  currency: string;
  requestedTermMonths: number;
  purpose: string;
  monthlyIncomeSnapshot: string;
  monthlyDebtsSnapshot: string;
  creditScoreSnapshot: number | null;
  analystRecommendation: AnalystRecommendation | null;
  analystScore: number | null;
  decisionComment: string | null;
  submittedBy: UserSummary | null;
  reviewedBy: UserSummary | null;
  decidedBy: UserSummary | null;
  submittedAt: string | null;
  reviewedAt: string | null;
  decidedAt: string | null;
  createdAt: string;
  updatedAt: string;
}

export interface LoanApplicationPermissions {
  canEdit: boolean;
  canDelete: boolean;
  canSubmit: boolean;
  canReview: boolean;
  canRecommend: boolean;
  canApprove: boolean;
  canReject: boolean;
  canDisburse: boolean;
  canComment: boolean;
  canManageCollateral: boolean;
}

export interface LoanApplicationComment {
  id: string;
  author: UserSummary | null;
  body: string;
  type: ApplicationCommentType;
  createdAt: string;
}

export interface LoanApplicationCollateral {
  id: string;
  type: CollateralType;
  description: string;
  estimatedValue: string;
  currency: string;
  status: CollateralStatus;
  pledgedAt: string;
  releasedAt: string | null;
  createdAt: string;
  updatedAt: string;
}

export interface LoanApplicationCustomerDetails {
  nationalId: string;
  country: string;
  email: string | null;
  phone: string | null;
  employmentStatus: string;
  status: string;
  monthlyIncome: string;
  monthlyDebts: string;
  creditScore: number | null;
}

export interface LoanApplicationEligibility {
  eligible: boolean;
  reasons: EligibilityReason[];
}

export interface LoanApplicationDetail extends LoanApplicationSummary {
  calculation: LoanCalculation | null;
  eligibility: LoanApplicationEligibility | null;
  customerDetails: LoanApplicationCustomerDetails | null;
  comments: LoanApplicationComment[];
  collaterals: LoanApplicationCollateral[];
  permissions: LoanApplicationPermissions;
  loan: LoanSummary | null;
}

export interface LoanApplicationPayload {
  customerId?: string;
  loanOfferId: string;
  requestedAmount: string;
  currency?: string;
  requestedTermMonths: number;
  purpose: string;
}

export interface RecommendationPayload {
  recommendation: AnalystRecommendation;
  score?: number | null;
  note?: string;
}

export interface CollateralPayload {
  type: CollateralType;
  description: string;
  estimatedValue: string;
  currency?: string;
  status?: CollateralStatus;
  pledgedAt?: string;
}
