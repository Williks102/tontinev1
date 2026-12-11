import { Stack } from 'expo-router';

import { colors, fonts } from '@/lib/theme';

/** Espace administrateur : onglets (tableau de bord, retraits, recharges, bulles, plus) et écrans de détail par-dessus. */
export default function AdminLayout() {
  return (
    <Stack
      screenOptions={{
        headerTintColor: colors.brand,
        headerTitleStyle: { color: colors.ink, fontFamily: fonts.display },
        headerShadowVisible: false,
        headerStyle: { backgroundColor: colors.surface },
        contentStyle: { backgroundColor: colors.surface },
      }}
    >
      <Stack.Screen name="(tabs)" options={{ headerShown: false }} />
      <Stack.Screen name="mfa" options={{ title: 'Double authentification' }} />
      <Stack.Screen name="insights" options={{ title: 'Statistiques' }} />
      <Stack.Screen name="identity" options={{ title: 'Identités à vérifier' }} />
      <Stack.Screen name="settings" options={{ title: 'Barème de parrainage' }} />
      <Stack.Screen name="cards/[id]" options={{ title: 'Carte' }} />
      <Stack.Screen name="users" options={{ title: 'Utilisateurs' }} />
      <Stack.Screen name="audit" options={{ title: 'Journal d\'audit' }} />
      <Stack.Screen name="support/[id]" options={{ title: 'Conversation' }} />
    </Stack>
  );
}
