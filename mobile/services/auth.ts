import { api } from './api';
import type { AuthResponse, User } from '@/lib/types';

export interface RegisterInput {
  full_name: string;
  phone: string;
  password: string;
  email?: string;
  referral_code?: string;
}

export const register = (input: RegisterInput) =>
  api<AuthResponse>('/auth/register', { method: 'POST', body: input, public: true });

export const login = (phone: string, password: string, otpCode?: string) =>
  api<AuthResponse>('/auth/login', { method: 'POST', body: { phone, password, ...(otpCode ? { otp_code: otpCode } : {}) }, public: true });

export const fetchMe = () => api<User>('/auth/me');

export const logout = () => api<null>('/auth/logout', { method: 'POST' });
