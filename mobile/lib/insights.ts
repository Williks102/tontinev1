import type { Tone } from '@/components/ui/Surface';

/** Période demandée à l'API : nombre de jours glissants, ou période « en cours » (jour, semaine, mois). */
export type InsightRange = 7 | 30 | 90 | 'day' | 'week' | 'month';

export const RANGE_PARAM = (range: InsightRange): string => (typeof range === 'number' ? `days=${range}` : `period=${range}`);

/** Avec quoi la période est comparée (durées égales : même nombre de jours écoulés). */
export const COMPARED_WITH: Record<string, string> = {
  day: 'hier (journée entière)',
  week: 'la semaine dernière (même nombre de jours)',
  month: 'le mois dernier (même quantième)',
};
export const comparedWith = (range: InsightRange): string => (typeof range === 'number' ? 'la période précédente' : COMPARED_WITH[range]);

const MONTHS = ['janv.', 'févr.', 'mars', 'avr.', 'mai', 'juin', 'juil.', 'août', 'sept.', 'oct.', 'nov.', 'déc.'];

/** « 2026-12-05 » → « 5 déc. » */
export function formatDay(date: string): string {
  const [, m, d] = date.split('-').map(Number);
  return `${d} ${MONTHS[m - 1]}`;
}

/** Évolution par rapport à la période précédente, toujours dite en texte (jamais la couleur seule). */
export function trend(current: number, previous: number, goodWhenUp: boolean | null, range: InsightRange): { text: string; tone: Tone } {
  const label = comparedWith(range);
  if (previous === 0 && current === 0) return { text: 'Stable : aucune activité', tone: 'muted' };
  if (previous === 0) return { text: `Nouveau : rien sur ${label}`, tone: goodWhenUp === null ? 'brand' : 'success' };
  const pct = Math.round(((current - previous) / previous) * 100);
  if (pct === 0) return { text: `Stable vs ${label}`, tone: 'muted' };
  const up = pct > 0;
  const tone: Tone = goodWhenUp === null ? 'brand' : up === goodWhenUp ? 'success' : 'danger';
  return { text: `${up ? '+' : '−'}${Math.abs(pct)} % vs ${label}`, tone };
}
