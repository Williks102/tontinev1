import * as Notifications from 'expo-notifications';
import * as SecureStore from 'expo-secure-store';
import { Platform } from 'react-native';

import { api } from './api';

const PUSH_TOKEN_KEY = 'push_token';

/** Canal Android utilisé par le serveur (`channel_id: default`). */
const CHANNEL_ID = 'default';

/** Affiche aussi les notifications reçues quand l'application est ouverte. */
export function setupNotificationHandler(): void {
  Notifications.setNotificationHandler({
    handleNotification: async () => ({ shouldShowBanner: true, shouldShowList: true, shouldPlaySound: true, shouldSetBadge: false }),
  });
}

/**
 * Demande l'autorisation de notifier, puis envoie le jeton FCM du téléphone à l'API (POST /devices).
 * Ne lève jamais : sans Firebase configuré ou si l'utilisateur refuse, l'application fonctionne sans notifications.
 */
export async function registerForPush(): Promise<void> {
  try {
    if (Platform.OS !== 'android') return;

    await Notifications.setNotificationChannelAsync(CHANNEL_ID, { name: 'Notifications', importance: Notifications.AndroidImportance.HIGH });

    let { status, canAskAgain } = await Notifications.getPermissionsAsync();
    if (status !== 'granted' && canAskAgain) ({ status } = await Notifications.requestPermissionsAsync());
    if (status !== 'granted') return;

    // Jeton natif FCM : le serveur envoie directement à Firebase (pas par le service Expo)
    const { data } = await Notifications.getDevicePushTokenAsync();
    if (typeof data !== 'string' || data.length < 20) return;

    await api('/devices', { method: 'POST', body: { push_token: data } });
    await SecureStore.setItemAsync(PUSH_TOKEN_KEY, data);
  } catch {
    // Pas de notifications (Firebase absent, réseau coupé…) : sans gravité
  }
}

/** À appeler AVANT de quitter la session : le jeton ne doit plus recevoir les notifications de ce compte. */
export async function unregisterPush(): Promise<void> {
  try {
    const token = await SecureStore.getItemAsync(PUSH_TOKEN_KEY);
    if (!token) return;
    await api('/devices', { method: 'DELETE', body: { push_token: token } });
    await SecureStore.deleteItemAsync(PUSH_TOKEN_KEY);
  } catch {
    // Le serveur supprime de toute façon un jeton qu'un autre compte réenregistre
  }
}

/** Écran à ouvrir quand on touche une notification, d'après les données envoyées par le serveur. */
export function routeForNotification(data: Record<string, unknown> | undefined, isAdmin = false): { pathname: string; params?: Record<string, string> } | null {
  if (!data) return null;
  // Un administrateur n'a que l'espace admin : ses notifications mènent à ses messages
  if (isAdmin) return data.admin_support ? { pathname: '/admin/messages' } : null;
  if (typeof data.bubble_id === 'string') return { pathname: '/bubbles/[id]', params: { id: data.bubble_id } };
  if (typeof data.card_id === 'string') return { pathname: '/cards/[id]', params: { id: data.card_id } };
  if (data.support) return { pathname: '/support' };
  if (data.withdrawal_id) return { pathname: '/wallet' };
  if (data.referral_id) return { pathname: '/referral' };
  return null;
}
