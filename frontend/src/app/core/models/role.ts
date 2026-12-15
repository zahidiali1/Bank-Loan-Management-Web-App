export enum UserRole {
  LoanOfficer = 'ROLE_LOAN_OFFICER',
  CreditAnalyst = 'ROLE_CREDIT_ANALYST',
  LendingManager = 'ROLE_LENDING_MANAGER',
  Admin = 'ROLE_ADMIN',
}

export const ROLE_LABELS: Record<UserRole, string> = {
  [UserRole.LoanOfficer]: 'Loan Officer',
  [UserRole.CreditAnalyst]: 'Credit Analyst',
  [UserRole.LendingManager]: 'Lending Manager',
  [UserRole.Admin]: 'Admin',
};

export const ALL_ROLES: readonly UserRole[] = Object.values(UserRole);
