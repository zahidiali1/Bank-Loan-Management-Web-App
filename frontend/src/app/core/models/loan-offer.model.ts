export type LoanOfferType = 'PERSONAL' | 'HOME' | 'AUTO' | 'BUSINESS';

export interface LoanOffer {
  id: string;
  name: string;
  slug: string;
  type: LoanOfferType;
  currency: string;
  description?: string | null;
  annualInterestRate: string;
  minAmount: string;
  maxAmount: string;
  minTermMonths: number;
  maxTermMonths: number;
  processingFeeRate: string;
  processingFeeFixed: string;
  minMonthlyIncome?: string | null;
  maxDebtToIncomeRatio?: string | null;
  minCreditScore?: number | null;
  minAge?: number | null;
  employmentRequired: boolean;
  collateralRequired: boolean;
  isActive: boolean;
  createdAt: string;
}
