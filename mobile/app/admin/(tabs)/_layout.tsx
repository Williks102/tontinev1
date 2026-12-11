import { Ionicons } from '@expo/vector-icons';
import { useQuery } from '@tanstack/react-query';
import { Redirect, Tabs } from 'expo-router';
import type { ComponentProps } from 'react';
import type { ColorValue } from 'react-native';

import { useAdminUnread } from '@/hooks/useAdminUnread';
import { colors, fonts } from '@/lib/theme';
import { fetchAdminMfa } from '@/services/admin';

type IconName = ComponentProps<typeof Ionicons>['name'];

const tab = (title: string, active: IconName, idle: IconName) => ({
  title,
  tabBarIcon: ({ color, focused, size }: { color: ColorValue; focused: boolean; size: number }) => (
    <Ionicons name={focused ? active : idle} size={size} color={typeof color === 'string' ? color : colors.brand} />
  ),
});

export default function AdminTabs() {
  const unread = useAdminUnread();
  const mfa = useQuery({ queryKey: ['admin', 'mfa'], queryFn: fetchAdminMfa });

  // Double authentification obligatoire et pas encore activée : seule l'inscription est accessible
  if (mfa.data?.required && !mfa.data.enabled) return <Redirect href="/admin/mfa" />;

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
      <Tabs.Screen name="payments" options={{ ...tab('Paiements', 'swap-vertical', 'swap-vertical-outline'), title: 'Paiements' }} />
      <Tabs.Screen name="epargnes" options={{ ...tab('Épargnes', 'wallet', 'wallet-outline'), title: 'Épargnes' }} />
      <Tabs.Screen
        name="messages"
        options={{
          ...tab('Messages', 'chatbubbles', 'chatbubbles-outline'),
          tabBarBadge: unread.conversations > 0 ? unread.conversations : undefined,
          tabBarBadgeStyle: { backgroundColor: colors.danger, color: colors.white, fontFamily: fonts.bodyBold },
          tabBarAccessibilityLabel: unread.conversations > 0 ? `Messages, ${unread.conversations} conversation${unread.conversations > 1 ? 's' : ''} avec un message non lu` : 'Messages',
        }}
      />
      <Tabs.Screen name="more" options={{ ...tab('Plus', 'ellipsis-horizontal-circle', 'ellipsis-horizontal-circle-outline') }} />
    </Tabs>
  );
}
