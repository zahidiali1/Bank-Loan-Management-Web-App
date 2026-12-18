export type EmploymentStatus = 'EMPLOYED' | 'SELF_EMPLOYED' | 'UNEMPLOYED' | 'RETIRED' | 'STUDENT';
export type CustomerStatus = 'ACTIVE' | 'ARCHIVED';

export interface Customer {
  id: string;
  externalRef?: string | null;
  firstName: string;
  lastName: string;
  email?: string | null;
  phone?: string | null;
  dateOfBirth: string;
  nationalId: string;
  addressLine1: string;
  addressLine2?: string | null;
  city: string;
  country: string;
  employmentStatus: EmploymentStatus;
  employerName?: string | null;
  monthlyIncome: string;
  monthlyDebts: string;
  creditScore?: number | null;
  status: CustomerStatus;
  notes?: string | null;
  createdAt: string;
}

export interface PagedResponse<T> {
  items: T[];
  pagination: { page: number; limit: number; total: number; pages: number };
}
