import { api } from './api';
import type { Card, CardWithBalance, CardWithdrawal } from '@/lib/types';

export const fetchCards = async (): Promise<Card[]> => (await api<{ data: Card[] }>('/cards')).data;

export const fetchCard = (id: string) => api<Card>(`/cards/${id}`);

export interface CreateCardInput {
  title: string;
  daily_amount: number;
  total_days: number;
}

export const createCard = (input: CreateCardInput) => api<Card>('/cards', { method: 'POST', body: input });

/** day_index : la case que l'on croit être la prochaine (protège du double appui). */
export const payCard = (id: string, dayIndex: number) =>
  api<CardWithBalance>(`/cards/${id}/pay`, { method: 'POST', body: { day_index: dayIndex } });

export const withdrawCard = (id: string) => api<CardWithdrawal>(`/cards/${id}/withdraw`, { method: 'POST' });
