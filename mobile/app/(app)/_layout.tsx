import { Stack } from 'expo-router';

import { colors, fonts } from '@/lib/theme';

export default function AppLayout() {
  return (
    <Stack screenOptions={{ headerTintColor: colors.brand, headerTitleStyle: { color: colors.ink, fontFamily: fonts.display }, headerShadowVisible: false, headerStyle: { backgroundColor: colors.surface }, contentStyle: { backgroundColor: colors.surface } }}>
      <Stack.Screen name="(tabs)" options={{ headerShown: false }} />
      <Stack.Screen name="profile" options={{ title: 'Mon profil' }} />
      <Stack.Screen name="recharge" options={{ title: 'Recharger mon portefeuille' }} />
      <Stack.Screen name="cards/new" options={{ title: 'Nouvelle carte' }} />
      <Stack.Screen name="cards/[id]" options={{ title: 'Ma carte' }} />
      <Stack.Screen name="bubbles/[id]" options={{ title: 'Ma bulle' }} />
      <Stack.Screen name="withdraw" options={{ title: 'Retirer de l\'argent' }} />
      <Stack.Screen name="referral" options={{ title: 'Parrainage' }} />
      <Stack.Screen name="identity" options={{ title: 'Vérifier mon identité' }} />
      <Stack.Screen name="support" options={{ title: 'Support' }} />
      <Stack.Screen name="verify-phone" options={{ title: 'Vérifier mon numéro' }} />
    </Stack>
  );
}
