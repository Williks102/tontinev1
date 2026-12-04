import { Stack } from 'expo-router';

import { colors } from '@/lib/theme';

export default function AppLayout() {
  return (
    <Stack screenOptions={{ headerTintColor: colors.brand, headerTitleStyle: { color: colors.ink } }}>
      <Stack.Screen name="index" options={{ headerShown: false }} />
      <Stack.Screen name="recharge" options={{ title: 'Recharger mon portefeuille' }} />
      <Stack.Screen name="cards/index" options={{ title: 'Mes cartes' }} />
      <Stack.Screen name="cards/new" options={{ title: 'Nouvelle carte' }} />
      <Stack.Screen name="cards/[id]" options={{ title: 'Ma carte' }} />
      <Stack.Screen name="bubbles/index" options={{ title: 'Bulles' }} />
      <Stack.Screen name="bubbles/[id]" options={{ title: 'Ma bulle' }} />
      <Stack.Screen name="withdraw" options={{ title: 'Retirer de l\'argent' }} />
      <Stack.Screen name="admin/index" options={{ title: 'Administration' }} />
      <Stack.Screen name="admin/withdrawals" options={{ title: 'Retraits' }} />
      <Stack.Screen name="admin/bubbles" options={{ title: 'Bulles (admin)' }} />
      <Stack.Screen name="referral" options={{ title: 'Parrainage' }} />
      <Stack.Screen name="identity" options={{ title: 'Vérifier mon identité' }} />
      <Stack.Screen name="support" options={{ title: 'Support' }} />
      <Stack.Screen name="verify-phone" options={{ title: 'Vérifier mon numéro' }} />
      <Stack.Screen name="admin/settings" options={{ title: 'Barème de parrainage' }} />
      <Stack.Screen name="admin/identity" options={{ title: 'Identités à vérifier' }} />
      <Stack.Screen name="admin/support/index" options={{ title: 'Support' }} />
      <Stack.Screen name="admin/support/[id]" options={{ title: 'Conversation' }} />
    </Stack>
  );
}
