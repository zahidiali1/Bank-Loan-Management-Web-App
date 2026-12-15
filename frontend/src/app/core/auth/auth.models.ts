import { UserRole } from '../models/role';

export interface AuthUser {
  id: string;
  email: string;
  firstName: string;
  lastName: string;
  fullName: string;
  role: UserRole;
  roles: string[];
  twoFactorEnabled: boolean;
}

export interface LoginRequest {
  email: string;
  password: string;
}

export interface LoginSuccessResponse {
  token: string;
  twoFactorRequired: false;
  user: AuthUser;
}

export interface LoginTwoFactorResponse {
  twoFactorRequired: true;
  twoFactorToken: string;
  message: string;
}

export type LoginResponse = LoginSuccessResponse | LoginTwoFactorResponse;

export interface TwoFactorVerifyRequest {
  token: string;
  code: string;
}

export interface ForgotPasswordRequest {
  email: string;
}

export interface ResetPasswordRequest {
  token: string;
  password: string;
}

export interface TwoFactorSetupResponse {
  enabled: boolean;
  secret: string | null;
  provisioningUri: string;
  issuer: string;
}

export interface MessageResponse {
  message: string;
}
