import { api } from './api';
import type { Bubble, BubbleDiscover, BubbleWithBalance } from '@/lib/types';

export const fetchBubbles = async (): Promise<Bubble[]> => (await api<{ data: Bubble[] }>('/bubbles')).data;

export const fetchBubbleDiscover = () => api<BubbleDiscover>('/bubbles/discover');

export const fetchBubble = (id: string) => api<Bubble>(`/bubbles/${id}`);

export const joinBubble = (id: string, positions: number) => api<Bubble>(`/bubbles/${id}/join`, { method: 'POST', body: { positions } });

export const leaveBubble = (id: string) => api<Bubble>(`/bubbles/${id}/leave`, { method: 'POST' });

export const payBubbleCycle = (id: string, cycleNumber: number) =>
  api<BubbleWithBalance>(`/bubbles/${id}/cycles/${cycleNumber}/pay`, { method: 'POST' });
