import { NotificationChannel } from '../models/settings.model';
import { UserRole } from '../models/role';

export interface AuthUser {
  id: string;
  email: string;
  firstName: string;
  lastName: string;
  fullName: string;
  phone: string | null;
  role: UserRole;
  roles: string[];
  jobTitle: string;
  jobResponsibilities: string;
  twoFactorEnabled: boolean;
  language: string;
  displayCurrency: string;
  notificationChannel: NotificationChannel;
  profilePictureUrl: string | null;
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
