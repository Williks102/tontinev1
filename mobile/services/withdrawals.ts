import { api } from './api';
import type { Withdrawal, WithdrawalWithBalance } from '@/lib/types';

export const fetchWithdrawals = async (): Promise<Withdrawal[]> => (await api<{ data: Withdrawal[] }>('/withdrawals')).data;

export const createWithdrawal = (input: { amount: number; network: string; phone: string; password: string }) =>
  api<WithdrawalWithBalance>('/withdrawals', { method: 'POST', body: input });

export const cancelWithdrawal = (id: string) => api<WithdrawalWithBalance>(`/withdrawals/${id}/cancel`, { method: 'POST' });
