import { api } from './api';
import type { AdminBubble, AdminDeposit, AdminStats, AdminUser, AuditEntry, Withdrawal } from '@/lib/types';

export const fetchAdminStats = () => api<AdminStats>('/admin/stats');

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

export const fetchAdminDeposits = async (status?: string): Promise<AdminDeposit[]> =>
  (await api<{ data: AdminDeposit[] }>(`/admin/deposits${status ? `?status=${status}` : ''}`)).data;

export const fetchAdminUsers = (q: string) => api<AdminUser[]>(`/admin/users?q=${encodeURIComponent(q)}`);
export const setUserBanned = (id: string, banned: boolean) => api<AdminUser>(`/admin/users/${id}/${banned ? 'ban' : 'unban'}`, { method: 'POST' });
export const fetchAdminAudit = () => api<AuditEntry[]>('/admin/audit');
