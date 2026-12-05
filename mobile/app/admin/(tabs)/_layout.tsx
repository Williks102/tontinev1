import { Ionicons } from '@expo/vector-icons';
import { Tabs } from 'expo-router';
import type { ComponentProps } from 'react';
import type { ColorValue } from 'react-native';

import { colors, fonts } from '@/lib/theme';

type IconName = ComponentProps<typeof Ionicons>['name'];

const tab = (title: string, active: IconName, idle: IconName) => ({
  title,
  tabBarIcon: ({ color, focused, size }: { color: ColorValue; focused: boolean; size: number }) => (
    <Ionicons name={focused ? active : idle} size={size} color={typeof color === 'string' ? color : colors.brand} />
  ),
});

export default function AdminTabs() {
  return (
    <Tabs
      screenOptions={{
        headerTitleStyle: { color: colors.ink, fontFamily: fonts.display },
        headerShadowVisible: false,
        headerStyle: { backgroundColor: colors.surface },
        sceneStyle: { backgroundColor: colors.surface },
        tabBarActiveTintColor: colors.brand,
        tabBarInactiveTintColor: colors.muted,
        tabBarLabelStyle: { fontSize: 11, fontFamily: fonts.bodyBold },
        tabBarStyle: { backgroundColor: colors.white, borderTopColor: colors.line, minHeight: 64, paddingTop: 6 },
      }}
    >
      <Tabs.Screen name="index" options={{ ...tab('Tableau de bord', 'speedometer', 'speedometer-outline'), title: 'Tableau de bord', tabBarLabel: 'Bord' }} />
      <Tabs.Screen name="withdrawals" options={{ ...tab('Retraits', 'arrow-up-circle', 'arrow-up-circle-outline') }} />
      <Tabs.Screen name="deposits" options={{ ...tab('Recharges', 'arrow-down-circle', 'arrow-down-circle-outline') }} />
      <Tabs.Screen name="epargnes" options={{ ...tab('Épargnes', 'wallet', 'wallet-outline'), title: 'Épargnes' }} />
      <Tabs.Screen name="more" options={{ ...tab('Plus', 'ellipsis-horizontal-circle', 'ellipsis-horizontal-circle-outline') }} />
    </Tabs>
  );
}
