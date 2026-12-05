import * as Notifications from 'expo-notifications';
import { useRouter } from 'expo-router';
import { useEffect } from 'react';

import type { User } from '@/lib/types';
import { registerForPush, routeForNotification, setupNotificationHandler } from '@/services/push';

setupNotificationHandler();

/** Enregistre le téléphone pour les notifications dès qu'un membre est connecté, et ouvre l'écran voulu quand on touche une notification. */
export function usePushNotifications(user: User | null): void {
  const router = useRouter();
  const userId = user?.id;
  const isMember = !!user && user.role !== 'admin'; // l'espace administrateur n'a pas encore d'écrans ciblés par notification

  useEffect(() => {
    if (userId && isMember) void registerForPush();
  }, [userId, isMember]);

  useEffect(() => {
    if (!isMember) return;
    const open = (data: Record<string, unknown> | undefined) => {
      const target = routeForNotification(data);
      if (target) router.push(target as never);
    };
    const subscription = Notifications.addNotificationResponseReceivedListener((response) => open(response.notification.request.content.data));
    // Application lancée en touchant une notification
    void Notifications.getLastNotificationResponseAsync().then((response) => {
      if (response) open(response.notification.request.content.data);
    });
    return () => subscription.remove();
  }, [isMember, router]);
}
