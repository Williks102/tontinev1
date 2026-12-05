import { useQueryClient } from '@tanstack/react-query';
import * as Notifications from 'expo-notifications';
import { useRouter } from 'expo-router';
import { useEffect } from 'react';

import type { User } from '@/lib/types';
import { registerForPush, routeForNotification, setupNotificationHandler } from '@/services/push';

setupNotificationHandler();

/**
 * Enregistre le téléphone pour les notifications dès qu'un compte est connecté (membre ou administrateur),
 * actualise la pastille des messages quand une notification arrive, et ouvre l'écran voulu quand on la touche.
 */
export function usePushNotifications(user: User | null): void {
  const router = useRouter();
  const queryClient = useQueryClient();
  const userId = user?.id;
  const isAdmin = user?.role === 'admin';

  useEffect(() => {
    if (userId) void registerForPush();
  }, [userId]);

  useEffect(() => {
    if (!userId) return;
    const open = (data: Record<string, unknown> | undefined) => {
      const target = routeForNotification(data, isAdmin);
      if (target) router.push(target as never);
    };
    const received = Notifications.addNotificationReceivedListener(() => {
      void queryClient.invalidateQueries({ queryKey: ['admin', 'support'] });
    });
    const tapped = Notifications.addNotificationResponseReceivedListener((response) => open(response.notification.request.content.data));
    // Application lancée en touchant une notification
    void Notifications.getLastNotificationResponseAsync().then((response) => {
      if (response) open(response.notification.request.content.data);
    });
    return () => {
      received.remove();
      tapped.remove();
    };
  }, [userId, isAdmin, router, queryClient]);
}
