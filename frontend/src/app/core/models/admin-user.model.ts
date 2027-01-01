import { UserRole } from './role';

export interface AdminUser {
  id: string;
  email: string;
  firstName: string;
  lastName: string;
  fullName: string;
  phone: string | null;
  role: UserRole;
  isActive: boolean;
  twoFactorEnabled: boolean;
  lastLoginAt: string | null;
  createdAt: string;
  updatedAt: string;
}

export interface AdminUserPagination {
  page: number;
  limit: number;
  total: number;
  pages: number;
}

export interface AdminUserListResponse {
  items: AdminUser[];
  pagination: AdminUserPagination;
}

export interface AdminUserListFilters {
  q?: string;
  role?: string;
  status?: 'active' | 'inactive' | '';
  page?: number;
  limit?: number;
}

export interface AdminUserPayload {
  email?: string;
  firstName?: string;
  lastName?: string;
  phone?: string | null;
  role?: UserRole;
  password?: string;
}

export interface AdminUserResponse {
  user: AdminUser;
}
