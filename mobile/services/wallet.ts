import { api } from './api';
import type { Deposit, PaymentMethods, Wallet } from '@/lib/types';

export const fetchWallet = () => api<Wallet>('/wallet');

export const fetchPaymentMethods = () => api<PaymentMethods>('/wallet/methods');

export interface CreateDepositInput {
  amount: number;
  provider: string;
  network?: string;
  phone?: string;
}

export const createDeposit = (input: CreateDepositInput) =>
  api<Deposit>('/wallet/deposits', { method: 'POST', body: input });

export const fetchDeposit = (id: string) => api<Deposit>(`/wallet/deposits/${id}`);
