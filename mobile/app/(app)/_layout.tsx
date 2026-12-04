import { Stack } from 'expo-router';

import { colors } from '@/lib/theme';

export default function AppLayout() {
  return (
    <Stack screenOptions={{ headerTintColor: colors.brand, headerTitleStyle: { color: colors.ink } }}>
      <Stack.Screen name="index" options={{ headerShown: false }} />
      <Stack.Screen name="recharge" options={{ title: 'Recharger mon portefeuille' }} />
    </Stack>
  );
}
