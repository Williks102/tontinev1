import { useQuery } from '@tanstack/react-query';

import { fetchSupportUnread } from '@/services/extras';

/** Réponses de l'équipe pas encore lues (cloche de l'accueil). Vérifié toutes les 30 s. */
export function useSupportUnread(): number {
  const query = useQuery({ queryKey: ['support', 'unread'], queryFn: fetchSupportUnread, refetchInterval: 30_000 });
  return query.data?.unread ?? 0;
}
