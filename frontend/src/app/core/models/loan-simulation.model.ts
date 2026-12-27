export interface EligibilityReason {
  code: string;
  message: string;
}

export interface LoanCalculation {
  principal: string;
  termMonths: number;
  monthlyPayment: string;
  processingFee: string;
  totalInterest: string;
  totalCost: string;
}

export interface AmortizationRow {
  sequenceNumber: number;
  dueDate: string;
  principalDue: string;
  interestDue: string;
  totalDue: string;
  remainingBalance: string;
}

export interface SimulationOffer {
  id: string;
  name: string;
  type: string;
  currency: string;
  annualInterestRate: string;
}

export interface SimulationResult {
  customer: { id: string; name: string; country: string };
  offer: SimulationOffer;
  eligibility: { eligible: boolean; reasons: EligibilityReason[] };
  calculation: LoanCalculation;
  schedule: AmortizationRow[];
}

export interface ComparisonItem {
  offer: SimulationOffer;
  eligible: boolean;
  reasons: EligibilityReason[];
  calculation: LoanCalculation | null;
}

export interface ComparisonResult {
  customer: { id: string; name: string; country: string };
  amount: string;
  termMonths: number;
  items: ComparisonItem[];
}
