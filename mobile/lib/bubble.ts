import type { Bubble } from './types';

export const periodLabel = (b: Pick<Bubble, 'period_unit' | 'period_value'>): string => {
  if (b.period_unit === 'month') return b.period_value === 1 ? 'chaque mois' : `tous les ${b.period_value} mois`;
  if (b.period_value === 1) return 'chaque jour';
  if (b.period_value === 7) return 'chaque semaine';
  return `tous les ${b.period_value} jours`;
};

export const statusLabel: Record<Bubble['status'], string> = {
  filling: 'Ouverte',
  ready: 'Complète',
  active: 'En cours',
  completed: 'Terminée',
  cancelled: 'Annulée',
};

export const formatDate = (iso: string): string => new Date(iso).toLocaleDateString('fr-FR', { day: 'numeric', month: 'short', year: 'numeric' });
