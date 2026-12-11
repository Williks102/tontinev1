import { api } from './api';
import { RANGE_PARAM, type InsightRange } from '@/lib/insights';
import type { AdminBubble, AdminInsights, AdminCard, AdminDeposit, AdminStats, AdminUser, AuditEntry, Withdrawal } from '@/lib/types';

export const fetchAdminStats = () => api<AdminStats>('/admin/stats');

export const fetchAdminInsights = (range: InsightRange) => api<AdminInsights>(`/admin/insights?${RANGE_PARAM(range)}`);

export const fetchAdminWithdrawals = async (status?: string): Promise<Withdrawal[]> =>
  (await api<{ data: Withdrawal[] }>(`/admin/withdrawals${status ? `?status=${status}` : ''}`)).data;

export const approveWithdrawal = (id: string) => api<Withdrawal>(`/admin/withdrawals/${id}/approve`, { method: 'POST' });
export const payWithdrawal = (id: string, payoutReference: string) =>
  api<Withdrawal>(`/admin/withdrawals/${id}/paid`, { method: 'POST', body: { payout_reference: payoutReference } });
export const rejectWithdrawal = (id: string, reason: string) =>
  api<Withdrawal>(`/admin/withdrawals/${id}/reject`, { method: 'POST', body: { reason } });

export const fetchAdminBubbles = () => api<AdminBubble[]>('/admin/bubbles');

export interface CreateBubbleInput {
  name: string;
  pot_amount: number;
  max_positions: number;
  period_unit: 'days' | 'month';
  period_value: number;
}
export const createAdminBubble = (input: CreateBubbleInput) => api<AdminBubble>('/admin/bubbles', { method: 'POST', body: input });
export const startAdminBubble = (id: string) => api<AdminBubble>(`/admin/bubbles/${id}/start`, { method: 'POST' });
export const cancelAdminBubble = (id: string) => api<AdminBubble>(`/admin/bubbles/${id}/cancel`, { method: 'POST' });

export const fetchAdminDeposits = (status: string | undefined, page: number) =>
  api<{ data: AdminDeposit[]; has_more: boolean }>(`/admin/deposits?page=${page}${status ? `&status=${status}` : ''}`);

export const fetchAdminUsers = (q: string) => api<AdminUser[]>(`/admin/users?q=${encodeURIComponent(q)}`);
export const setUserBanned = (id: string, banned: boolean) => api<AdminUser>(`/admin/users/${id}/${banned ? 'ban' : 'unban'}`, { method: 'POST' });
export const fetchAdminAudit = () => api<AuditEntry[]>('/admin/audit');

export const fetchAdminCards = (params: { status?: string; q?: string }, page: number) => {
  const parts = [`page=${page}`];
  if (params.status) parts.push(`status=${encodeURIComponent(params.status)}`);
  if (params.q) parts.push(`q=${encodeURIComponent(params.q)}`);
  return api<{ data: AdminCard[]; has_more: boolean; counts: { active: number; completed: number } }>(`/admin/cards?${parts.join('&')}`);
};
export const fetchAdminCard = (id: string) => api<AdminCard>(`/admin/cards/${id}`);

// ----- Double authentification (administrateurs) -----
export interface MfaStatus {
  enabled: boolean;
  required: boolean;
}
export const fetchAdminMfa = () => api<MfaStatus>('/admin/mfa');
export const setupAdminMfa = () => api<{ secret: string; otpauth_uri: string }>('/admin/mfa/setup', { method: 'POST' });
export const enableAdminMfa = (code: string) => api<{ enabled: boolean }>('/admin/mfa/enable', { method: 'POST', body: { code } });
export const disableAdminMfa = (password: string, code: string) =>
  api<{ enabled: boolean }>('/admin/mfa/disable', { method: 'POST', body: { password, code } });
