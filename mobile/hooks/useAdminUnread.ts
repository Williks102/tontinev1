import { useQuery } from '@tanstack/react-query';

import { fetchAdminSupportUnread } from '@/services/extras';

/** Messages de clients pas encore lus (pastille du menu, cloche, tableau de bord). Vérifié toutes les 30 s, et au retour dans l'application. */
export function useAdminUnread() {
  const query = useQuery({ queryKey: ['admin', 'support', 'unread'], queryFn: fetchAdminSupportUnread, refetchInterval: 30_000 });
  return { conversations: query.data?.conversations ?? 0, messages: query.data?.messages ?? 0 };
}
