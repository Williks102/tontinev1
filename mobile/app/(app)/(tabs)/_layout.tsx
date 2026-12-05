import { Ionicons } from '@expo/vector-icons';
import { Tabs } from 'expo-router';
import type { ComponentProps } from 'react';
import type { ColorValue } from 'react-native';

import { colors, fonts } from '@/lib/theme';

type IconName = ComponentProps<typeof Ionicons>['name'];

const tab = (title: string, active: IconName, idle: IconName) => ({
  title,
  tabBarIcon: ({ color, focused, size }: { color: ColorValue; focused: boolean; size: number }) => <Ionicons name={focused ? active : idle} size={size} color={typeof color === 'string' ? color : colors.brand} />,
});

export default function TabsLayout() {
  return (
    <Tabs
      screenOptions={{
        headerShown: false,
        tabBarActiveTintColor: colors.brand,
        tabBarInactiveTintColor: colors.muted,
        tabBarLabelStyle: { fontSize: 12, fontFamily: fonts.bodyBold },
        tabBarStyle: { backgroundColor: colors.white, borderTopColor: colors.line, minHeight: 64, paddingTop: 6 },
      }}
    >
      <Tabs.Screen name="index" options={tab('Accueil', 'home', 'home-outline')} />
      <Tabs.Screen name="cards/index" options={tab('Cartes', 'card', 'card-outline')} />
      <Tabs.Screen name="bubbles/index" options={tab('Bulles', 'people', 'people-outline')} />
      <Tabs.Screen name="wallet" options={tab('Portefeuille', 'wallet', 'wallet-outline')} />
    </Tabs>
  );
}
