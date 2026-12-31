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
  expiresInSeconds: number;
  resendAfterSeconds: number;
  maskedEmail: string;
  message: string;
}

export interface TwoFactorSessionMeta {
  maskedEmail: string;
  expiresAt: number;
  resendAvailableAt: number;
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

export interface TwoFactorResendRequest {
  token: string;
}

export interface AccountTwoFactorRequestResponse {
  message: string;
  expiresInSeconds: number;
  resendAfterSeconds: number;
}

export interface AccountTwoFactorConfirmResponse {
  message: string;
  enabled: boolean;
  user: AuthUser;
}

export interface MessageResponse {
  message: string;
}
